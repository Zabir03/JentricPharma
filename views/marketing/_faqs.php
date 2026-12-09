<?php
/**
 * FAQ content — requires _bootstrap.php to already be included (uses
 * $appName, $planMonthlyPrice, $planYearlyPrice, $refundDays). Rendered
 * visibly on the Pricing page and mirrored in that page's FAQPage JSON-LD —
 * kept in exactly one place so the schema never drifts from what's shown.
 */
$faqs = [
  ['What is pharmacy inventory management software?',
  'Pharmacy inventory management software helps a pharmacy record medicines, batches, quantities, expiry dates, purchase prices, and selling prices in one place. ' . $appName . ' combines this stock visibility with billing, purchasing, and supplier management, reducing repetitive manual work.'],
  ['What is ' . $appName . '?',
  $appName . ' is pharmacy management software for medical stores, retail pharmacies, and pharmacy chains. It combines medicine and batch inventory, expiry tracking, POS billing with GST invoices, purchases, supplier records, and sales reports in one platform that works on any device. It is built in Assam for pharmacies across India.'],
  ['Is ' . $appName . ' suitable for small pharmacies?',
  'Yes. The Small Pharmacy plan is designed for a single local pharmacy, with everyday billing, medicine inventory, stock and expiry visibility, purchases, suppliers, and support. Growing and professional pharmacies can choose plans with higher capacity and additional features.'],
  ['Does ' . $appName . ' generate GST-compliant invoices?',
   'Yes. Every sale automatically creates a GST-ready invoice that you can download as a PDF or share with customers directly on WhatsApp.'],
  ['Can I track medicine batches and expiry dates?',
   'Yes. Medicines are tracked by batch number, manufacturing date, and expiry date, and ' . $appName . ' surfaces medicines that are expiring soon or already expired so you can act before they become dead stock.'],
  ['Does the software support barcode scanning?',
   'Yes. You can scan medicines with a USB/Bluetooth barcode scanner or your phone camera, for both billing and adding new stock. You can also generate a barcode for products that don’t have one.'],
  ['Can I manage purchases and suppliers?',
   'Yes. You can record purchases against a supplier, keep each supplier’s profile and purchase history, and track the payment status of each purchase — stock updates automatically as purchases are received.'],
  ['What reports does ' . $appName . ' provide?',
   'You get daily and monthly sales reports, profit & loss with cost captured at the time of sale, and a view of your top medicines by profit. Low-stock and expiry visibility live in the Inventory and Alerts screens rather than a separate report.'],
  ['Is ' . $appName . ' suitable for multi-branch pharmacy chains?',
   'Yes. ' . $appName . ' supports both single-outlet pharmacies and multi-branch chains, with each pharmacy’s data kept fully isolated and secure.'],
  ['Can I control what staff can access?',
   'Yes. You can add staff accounts and grant access area by area — for example POS billing only, while inventory, purchases, or reports stay restricted to the owner or manager.'],
  ['Is this pharmacy software available in Assam and across India?',
   'Yes. ' . $appName . ' is built in Assam and designed for pharmacies across India, including single-outlet stores and multi-branch pharmacy businesses.'],
  ['Can pharmacies outside Assam use ' . $appName . '?',
   'Yes. The software is designed for Indian pharmacies wherever they operate. It provides pharmacy billing, inventory, medicine, purchase, supplier, customer, and reporting tools through the same platform.'],
  ['How much does ' . $appName . ' cost?',
   'Plans start at ' . \App\Core\PlanPricing::money((float)$planMonthlyPrice) . '/month, or ' . \App\Core\PlanPricing::money((float)$planYearlyPrice) . '/year for the annual plan. Both include POS billing, GST invoicing, medicine and batch inventory, expiry tracking, and barcode scanning. See the plan comparison below.'],
  ['Can I see a demo before I subscribe?',
   'Yes. You can watch the demo video on our Home page, or message us on WhatsApp to book a walkthrough of ' . $appName . ' for your pharmacy.'],
  ['How long does it take to get started?',
   'Most pharmacies are up and running the same day: create your account, add your medicines (one by one or via CSV import), and you can start billing immediately.'],
  ['Is there a refund if I’m not satisfied?',
   'Yes. ' . $appName . ' offers a ' . $refundDays . '-day refund window from your first payment — no questions asked.'],
  ['Is my pharmacy’s data secure?',
   'Yes. Each pharmacy’s data is fully isolated and protected with secure login, email verification, and role-based staff access.'],
];
