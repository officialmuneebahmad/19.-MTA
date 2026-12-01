<?php
/**
 * Multan Tech Accessories — Frequently Asked Questions View
 * Accordion style (<details>)
 */
?>
<div class="container" style="padding: 2rem 1.25rem; max-width: 850px;">
  <?php require MTA_APP . '/Views/partials/breadcrumb.php'; ?>

  <h1 style="font-size: 2.25rem; font-weight: 800; margin: 1rem 0 1.5rem;">Frequently Asked Questions (FAQ)</h1>

  <div style="display: flex; flex-direction: column; gap: 1rem; margin-top: 1.5rem;">
    
    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">How do I place an order?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        You can place an order directly through our website by adding items to your cart and completing the checkout form. Alternatively, you can click the "Order on WhatsApp" button on any product card or page to send your order details straight to our team at <strong><?= e(mta_setting('store_phone', mta_setting('phone_display', '0307-0655275'))) ?></strong>.
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">Do I need to pay an advance payment?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        <?php if ((string)mta_setting('advance_payment_required', '1') === '1'): ?>An advance of at least <strong><?= mta_money_precise(mta_setting('advance_minimum_amount', 100)) ?></strong> is required before dispatch (via JazzCash, EasyPaisa, or direct Bank Transfer). The remaining amount is paid per your selected arrangement, typically through <strong>Cash on Delivery (COD)</strong>.<?php else: ?>No advance payment is required by store policy. You can pay through <strong>Cash on Delivery (COD)</strong> when the courier brings your parcel.<?php endif; ?>
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">How does the Free Delivery promotion work?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        We offer two automatic free delivery rules:<br>
        1. <?php $freeThreshold = (float)mta_setting('delivery_free_threshold', 5000); ?><?php if ($freeThreshold > 0): ?>Any single order with a cart total of <strong><?= mta_money_precise($freeThreshold) ?> or more</strong> qualifies for free shipping.<?php else: ?>Free delivery by minimum subtotal is currently disabled.<?php endif; ?><br>
        2. All returning customers receive <strong>Free Delivery on their second order</strong>, matched automatically by your phone number.
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">Can I visit your physical store in Multan?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        Yes! Customers in Multan are welcome to pick up their orders directly at: <em>Al-Quresh Phase 3, Sher Shah Road, Multan, Punjab, Pakistan</em>. Direct pickup has zero delivery charges.
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">What warranty do you offer on accessories?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        <strong>We Offer 3 Days Check Warranty Only.</strong> Customers must inspect and test their accessory within 72 hours of receiving it. If there is any genuine technical issue, report it to our WhatsApp support line (0307-0655275).
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">Can I get a refund if I don't like the product?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        <strong>No Refund, Exchange can be made only for certain circumstances.</strong> We do not issue cash refunds or support change of mind returns. If an item has an intrinsic hardware defect covered under the 3-day warranty, an exchange for a replacement unit will be arranged.
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">Who pays for the courier fee when returning an item for exchange?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        <strong>The Customer has to Return parcel with their own money & courier.</strong> You are required to dispatch the item securely using any registered courier to our Multan warehouse at your own expense.
      </p>
    </details>

    <details style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <summary style="font-size: 1.05rem; font-weight: 700; cursor: pointer; color: var(--text);">Are your products authentic and original?</summary>
      <p style="margin-top: 0.75rem; font-size: 0.95rem; color: var(--text-muted); line-height: 1.6;">
        Multan Tech Accessories focuses on <strong>authentic, original branded hardware and standard accessories</strong> sourced from distributor feeds, and we do not list &ldquo;high copy,&rdquo; &ldquo;master copy,&rdquo; or replica items in our store catalog. Product specifications reflect published manufacturer and supplier data curated by our team. Every eligible item carries a <strong>3-Day Checking Warranty</strong> for manufacturing faults or model mismatches.
      </p>
    </details>

  </div>
</div>
