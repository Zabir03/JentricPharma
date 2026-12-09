<?php

namespace App\Models;

use PDO;
use RuntimeException;

/**
 * A pharmacy owner's view/edit of their OWN pharmacy's identity fields
 * (name, address, phone, email, GST number). Tenant-scoped like every
 * owner-facing model here — every query is filtered by pharmacy_id, never
 * a raw id alone, so an owner can only ever see or change their own
 * pharmacy.
 *
 * Self-service edits are deliberately capped: pharmacies.profile_edit_limit
 * (default 2, per-pharmacy so support can raise it for one pharmacy without
 * a code change) bounds how many times updateProfile() will succeed before
 * it starts throwing and pointing the owner at support. registration_number
 * is intentionally NOT editable here — it's tied to the separate
 * certificate-upload flow (see PharmacyCertificate) and stays admin-only.
 *
 * Deliberately separate from PlatformAdmin (which is super-admin-only,
 * unscoped, and has no edit limit) so an owner-facing route can never
 * accidentally reuse an admin method that skips the ownership check or the
 * edit cap.
 */
class PharmacyProfile
{
    public function __construct(private PDO $db) {}

    /** 36 Indian states/UTs with their GST state codes — a plain static list (not a DB table), used only to populate the state dropdown and to validate a submitted code. */
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
        '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
        '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur',
        '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
        '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '28' => 'Andhra Pradesh (Old)',
        '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu',
        '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana',
        '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory',
    ];

    public function get(int $pharmacyId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, pharmacy_code, name, address, phone, email, gst_number, registration_number,
                    state_code, state_name, drug_licence_no, business_type, pin_code, city,
                    bank_name, bank_account_name, bank_account_no, bank_ifsc, bank_branch, upi_id,
                    invoice_terms, signatory_name, signatory_designation,
                    profile_edits_used, profile_edit_limit
               FROM pharmacies WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Set the pharmacy's business type — retail (default), distributor, or
     * both. Only actually a Professional-plan capability: the CALLER
     * (route) must check PlanLimits::hasFeature($pid,'business.distributor_mode')
     * before invoking this with anything other than 'retail', since this
     * model has no access to PlanLimits/subscription state itself. This
     * label does not by itself unlock any new billing/tax logic — the
     * shared invoice/tax engine is completely unaffected by it.
     */
    public function updateBusinessType(int $pharmacyId, string $businessType): bool
    {
        if (!in_array($businessType, ['retail', 'distributor', 'retail_distributor'], true)) {
            throw new RuntimeException('Invalid business type.');
        }
        $stmt = $this->db->prepare('UPDATE pharmacies SET business_type = :bt WHERE id = :id');
        return $stmt->execute(['bt' => $businessType, 'id' => $pharmacyId]);
    }

    /**
     * Update tax/compliance configuration (state code, drug licence
     * number) — deliberately a SEPARATE method from updateProfile(),
     * because it does NOT consume the pharmacy's limited
     * profile_edits_used/profile_edit_limit budget. That limit exists to
     * bound how often identity fields (name/address/GST number) change;
     * state code and licence number are one-time compliance setup, not
     * something that should compete for the same scarce edit allowance.
     */
    public function updateTaxSettings(int $pharmacyId, array $fields): bool
    {
        $stateCode = trim((string)($fields['state_code'] ?? ''));
        if ($stateCode !== '' && !isset(self::STATES[$stateCode])) {
            throw new RuntimeException('Please choose a valid state.');
        }
        $stateName = $stateCode !== '' ? self::STATES[$stateCode] : null;
        $drugLicence = trim((string)($fields['drug_licence_no'] ?? ''));

        $stmt = $this->db->prepare(
            'UPDATE pharmacies SET state_code = :sc, state_name = :sn, drug_licence_no = :dl WHERE id = :id'
        );
        return $stmt->execute([
            'sc' => $stateCode !== '' ? $stateCode : null,
            'sn' => $stateName,
            'dl' => $drugLicence !== '' ? $drugLicence : null,
            'id' => $pharmacyId,
        ]);
    }

    /**
     * Bank details, terms and authorised signatory printed on A4 / distributor
     * invoices. Every field is optional and is only ever PRINTED when the owner
     * filled it in (an empty bank section is never drawn). Like tax settings,
     * this does not count against the identity-edit allowance.
     */
    public function updateInvoiceSettings(int $pharmacyId, array $f): bool
    {
        $t = fn(string $k, int $max) => ($v = mb_substr(trim((string)($f[$k] ?? '')), 0, $max)) !== '' ? $v : null;
        $pin = $t('pin_code', 10);
        if ($pin !== null && !preg_match('/^\d{6}$/', $pin)) {
            throw new RuntimeException('PIN code must be 6 digits.');
        }
        $city = $t('city', 80);
        $ifsc = $t('bank_ifsc', 20);
        if ($ifsc !== null) {
            $ifsc = strtoupper($ifsc);
            if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                throw new RuntimeException('IFSC should look like HDFC0001234 (4 letters, a zero, 6 letters/digits).');
            }
        }
        $acct = $t('bank_account_no', 40);
        if ($acct !== null && !preg_match('/^[0-9A-Za-z\- ]{6,40}$/', $acct)) {
            throw new RuntimeException('Account number should be 6-40 letters/digits.');
        }
        $upi = $t('upi_id', 80);
        if ($upi !== null && !preg_match('/^[A-Za-z0-9.\-_]{2,}@[A-Za-z0-9.\-]{2,}$/', $upi)) {
            throw new RuntimeException('UPI ID should look like name@bank.');
        }
        $stmt = $this->db->prepare(
            'UPDATE pharmacies SET pin_code = :pin, city = :city, bank_name = :bn, bank_account_name = :ban, bank_account_no = :bac,
                    bank_ifsc = :ifsc, bank_branch = :bb, upi_id = :upi, invoice_terms = :terms,
                    signatory_name = :sn, signatory_designation = :sd
              WHERE id = :id'
        );
        return $stmt->execute([
            'pin' => $pin, 'city' => $city, 'bn' => $t('bank_name', 120), 'ban' => $t('bank_account_name', 150), 'bac' => $acct,
            'ifsc' => $ifsc, 'bb' => $t('bank_branch', 120), 'upi' => $upi, 'terms' => $t('invoice_terms', 1000),
            'sn' => $t('signatory_name', 120), 'sd' => $t('signatory_designation', 80), 'id' => $pharmacyId,
        ]);
    }

    /**
     * Update the pharmacy's self-editable identity fields (name, address,
     * phone, email, GST number) in one go, counted as a single edit against
     * the pharmacy's profile_edit_limit. Throws once the limit is reached —
     * the caller (route) should show a "contact support" message when that
     * happens; PlatformAdmin::resetProfileEditCount() is the support-side
     * fix.
     *
     * @param array $fields ['name','address','phone','email','gst_number']
     *                       — any subset; missing keys are left unchanged.
     */
    public function updateProfile(int $pharmacyId, array $fields): bool
    {
        $current = $this->get($pharmacyId);
        if (!$current) {
            throw new RuntimeException('Pharmacy not found.');
        }
        if ((int)$current['profile_edits_used'] >= (int)$current['profile_edit_limit']) {
            throw new RuntimeException(
                "You've used all {$current['profile_edit_limit']} of your allowed profile edits. "
                . 'Please contact support to make further changes.'
            );
        }

        $name = array_key_exists('name', $fields) ? trim((string)$fields['name']) : $current['name'];
        if ($name === '') {
            throw new RuntimeException('Pharmacy name cannot be blank.');
        }
        $gstNumber = array_key_exists('gst_number', $fields) ? strtoupper(trim((string)$fields['gst_number'])) : $current['gst_number'];
        if ($gstNumber === '') $gstNumber = null;
        if ($gstNumber !== null && !preg_match('/^[0-9A-Z]{15}$/', $gstNumber)) {
            throw new RuntimeException('GST number should be 15 characters (letters and numbers), or left blank.');
        }
        $address = array_key_exists('address', $fields) ? (trim((string)$fields['address']) ?: null) : $current['address'];
        $phone = array_key_exists('phone', $fields) ? (trim((string)$fields['phone']) ?: null) : $current['phone'];
        $email = array_key_exists('email', $fields) ? (trim((string)$fields['email']) ?: null) : $current['email'];

        $stmt = $this->db->prepare(
            'UPDATE pharmacies
                SET name = :name, address = :address, phone = :phone, email = :email, gst_number = :gst,
                    profile_edits_used = profile_edits_used + 1
              WHERE id = :id AND profile_edits_used < profile_edit_limit'
        );
        $stmt->execute([
            'name' => $name, 'address' => $address, 'phone' => $phone, 'email' => $email,
            'gst' => $gstNumber, 'id' => $pharmacyId,
        ]);
        // rowCount() === 0 means another concurrent save already used up the
        // last allowed edit between our read and this write — surface the
        // same limit-reached message rather than silently no-op'ing.
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException(
                "You've used all {$current['profile_edit_limit']} of your allowed profile edits. "
                . 'Please contact support to make further changes.'
            );
        }
        return true;
    }
}
