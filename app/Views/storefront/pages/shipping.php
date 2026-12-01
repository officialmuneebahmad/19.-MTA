<?php
/**
 * Multan Tech Accessories — Shipping & Delivery Policy View
 */
?>
<div class="container" style="padding: 2rem 1.25rem; max-width: 850px;">
  <?php require MTA_APP . '/Views/partials/breadcrumb.php'; ?>

  <h1 style="font-size: 2.25rem; font-weight: 800; margin: 1rem 0 1.5rem;">Shipping & Delivery Policy</h1>

  <div style="font-size: 1rem; line-height: 1.8; color: var(--text);">
    
    <div style="background: var(--surface-2); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem 1.5rem; margin-bottom: 2rem;">
      <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--accent-strong); margin-bottom: 0.5rem;">Delivery Summary & Rules</h2>
      <ul style="list-style: none; display: flex; flex-direction: column; gap: 0.5rem; font-size: 0.95rem;">
        <?php $deliveryThreshold = (float)mta_setting('delivery_free_threshold', 5000); ?>
        <?php if ($deliveryThreshold > 0): ?><li>&#10003; <strong>FREE DELIVERY</strong> on orders of <strong><?= mta_money_precise($deliveryThreshold) ?></strong> or more.</li><?php else: ?><li>Free-delivery threshold promotions are currently disabled.</li><?php endif; ?>
        <li>&#10003; <strong>FREE DELIVERY ON YOUR 2ND ORDER</strong>: Returning customers who have placed at least one non-cancelled order receive complimentary delivery.</li>
        <li>&#10003; <strong>Multan Local Delivery:</strong> Local delivery fee of <strong><?= mta_money_precise(mta_setting('delivery_multan_charge', 100)) ?></strong> or free store pickup at Al-Quresh Phase 3, Sher Shah Road, Multan.</li>
        <li>&#10003; <strong>Standard Courier Fee:</strong> <strong><?= mta_money_precise(mta_setting('delivery_standard_charge', 250)) ?></strong> across all other cities in Pakistan.</li>
        <li>&#10003; <strong>Order Confirmation Payment:</strong> <?php if ((string)mta_setting('advance_payment_required', '1') === '1'): ?>A minimum advance of <strong><?= mta_money_precise(mta_setting('advance_minimum_amount', 100)) ?></strong> is required before dispatch, with the remaining amount payable per your selected delivery arrangement (typically via Cash on Delivery).<?php else: ?>No advance payment is required by store policy; Cash on Delivery is accepted.<?php endif; ?></li>
      </ul>
    </div>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">Courier Partners & Dispatch Timelines</h2>
    <p style="margin-bottom: 1.25rem;">
      We partner with Pakistan's premier courier networks including <strong>Trax Logistics, Leopards Courier, TCS, M&amp;P, and PostEx</strong>. Orders confirmed before 3:00 PM (PKT) Monday through Saturday are packed and handed over to couriers the same day.
    </p>

    <h3 style="font-size: 1.15rem; margin: 1.5rem 0 0.5rem;">Estimated Delivery Times:</h3>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.5rem;">
      <li><strong>Multan & Surrounding Districts:</strong> 24 to 48 hours.</li>
      <li><strong>Lahore, Faisalabad, Sialkot, Gujranwala:</strong> 2 to 3 business days.</li>
      <li><strong>Karachi, Hyderabad, Sukkur:</strong> 3 to 4 business days.</li>
      <li><strong>Islamabad, Rawalpindi, Peshawar:</strong> 2 to 3 business days.</li>
      <li><strong>Quetta, Gilgit, Azad Kashmir & Regional Areas:</strong> 4 to 6 business days.</li>
    </ul>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">Cash on Delivery (COD) Inspection</h2>
    <p style="margin-bottom: 1.25rem;">
      All packages are shipped in sealed tamper-proof flyers with order slips attached. You pay the exact amount stated on the order receipt directly to the delivery rider upon delivery.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">Live Order Tracking</h2>
    <p>
      Once dispatched, an SMS or WhatsApp notification is sent with your courier tracking number. You can also visit our <a href="/track-order" style="color: var(--accent-strong); font-weight: 600;">Track Order Page</a> anytime to view the live status of your parcel.
    </p>
  </div>
</div>
