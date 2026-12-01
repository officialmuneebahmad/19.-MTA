<?php
/**
 * Multan Tech Accessories — Terms & Conditions View
 */
?>
<div class="container" style="padding: 2rem 1.25rem; max-width: 850px;">
  <?php require MTA_APP . '/Views/partials/breadcrumb.php'; ?>

  <h1 style="font-size: 2.25rem; font-weight: 800; margin: 1rem 0 1.5rem;">Terms & Conditions</h1>

  <div style="font-size: 1rem; line-height: 1.8; color: var(--text);">
    <p style="margin-bottom: 1.25rem;">
      By accessing or placing an order through <strong>MultanTech.pk</strong>, you agree to comply with the following operating terms and business practices.
    </p>

    <h2 style="font-size: 1.4rem; margin: 1.75rem 0 0.5rem;">1. Ordering & Order Confirmation</h2>
    <p style="margin-bottom: 1.25rem;">
      Orders placed on our website constitute an offer to purchase. Because stock and prices fluctuate with global wholesale feeds, orders are confirmed once our team verifies stock and contacts you via phone or WhatsApp. We reserve the right to cancel orders with incorrect contact numbers or invalid addresses.
    </p>

    <h2 style="font-size: 1.4rem; margin: 1.75rem 0 0.5rem;">2. Pricing & Currency</h2>
    <p style="margin-bottom: 1.25rem;">
      All prices are stated in <strong>Pakistani Rupees (PKR)</strong>. If a technical error causes a product to display a price of zero, it represents an unpriced feed item ("Ask for Price") and cannot be purchased as a free item.
    </p>

    <h2 style="font-size: 1.4rem; margin: 1.75rem 0 0.5rem;">3. Order Booking & Security Deposit</h2>
    <p style="margin-bottom: 1.25rem;">
      <?php if ((string)mta_setting('advance_payment_required', '1') === '1'): ?>To reserve parcels for dispatch, a minimum advance of <strong><?= mta_money_precise(mta_setting('advance_minimum_amount', 100)) ?></strong> is required via JazzCash, EasyPaisa, or direct bank transfer before dispatch.<?php else: ?>No advance payment is required by store policy.<?php endif; ?> The remaining amount is payable according to your selected delivery arrangement (Cash on Delivery upon parcel arrival).
    </p>

    <h2 style="font-size: 1.4rem; margin: 1.75rem 0 0.5rem;">4. Warranty & Returns</h2>
    <p style="margin-bottom: 1.25rem;">
      All hardware items are covered strictly by our <strong>3-Day Checking Warranty</strong> (72 hours from parcel delivery). No cash refunds are issued; exchanges are granted exclusively for verified transit damage or manufacturing defects. In approved exchange cases, the customer is responsible for returning the parcel via courier at their own expense.
    </p>

    <h2 style="font-size: 1.4rem; margin: 1.75rem 0 0.5rem;">5. Governing Law</h2>
    <p>
      These terms are governed by the laws of Punjab, Islamic Republic of Pakistan. Any commercial disputes shall be subject to the exclusive jurisdiction of the courts of Multan.
    </p>
  </div>
</div>
