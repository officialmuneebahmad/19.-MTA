<?php
/**
 * Multan Tech Accessories — About Us View
 */
?>
<div class="container" style="padding: 2rem 1.25rem; max-width: 850px;">
  <?php require MTA_APP . '/Views/partials/breadcrumb.php'; ?>

  <h1 class="page-title" style="font-size: 2.25rem; font-weight: 800; margin: 1rem 0 1.5rem;">About Multan Tech Accessories</h1>

  <div style="font-size: 1rem; line-height: 1.8; color: var(--text);">
    <p style="margin-bottom: 1.25rem;">
      Welcome to <strong>Multan Tech Accessories</strong> (operating at <code>https://multantech.pk</code>). Founded and developed by <strong>Muneeb Ahmad</strong>, our e-commerce platform provides authentic computer hardware, fast charging devices, durable cables, sound systems, and gaming accessories directly to Pakistani consumers.
    </p>

    <h2 style="font-size: 1.5rem; margin: 2rem 0 1rem;">Our Origin & Mission</h2>
    <p style="margin-bottom: 1.25rem;">
      Pakistani consumers often face counterfeit accessories, exaggerated wattage ratings on chargers, and unclear specifications. Multan Tech Accessories was created to offer clearer product details and original accessories. Our catalog focuses on genuine branded hardware and standard accessories sourced from wholesale distributor feeds, with product titles and technical specifications edited by our team for clarity. Every eligible order is covered by our 3-day checking warranty for manufacturing defects or model mismatches.
    </p>

    <h2 style="font-size: 1.5rem; margin: 2rem 0 1rem;">Store Headquarters &amp; Founder</h2>
    <p style="margin-bottom: 1.25rem;">
      We are proud to serve our local community and all Pakistani tech enthusiasts from our physical headquarters:
    </p>
    <div style="background: var(--surface); border: 1px solid var(--border); border-left: 4px solid var(--accent-strong); border-radius: var(--radius-sm); padding: 1.5rem; margin-bottom: 1.5rem; display: flex; gap: 1.5rem; align-items: center; flex-wrap: wrap;">
      <img src="/assets/images/muneeb-ahmad.jpg" alt="Muneeb Ahmad" style="width: 84px; height: 84px; border-radius: 50%; object-fit: cover; border: 2px solid var(--primary); box-shadow: var(--shadow-sm); flex-shrink: 0;">
      <div>
        <div style="font-size: 1.1rem; font-weight: 700; margin-bottom: 0.25rem;">
          <a href="/author/muneeb-ahmad" style="color: var(--text); text-decoration: none;">Muneeb Ahmad</a>
          <span style="font-size: 0.8rem; font-weight: 600; color: var(--accent-strong); margin-left: 0.5rem; text-transform: uppercase;">Founder &amp; Lead Hardware Developer</span>
        </div>
        <div style="font-size: 0.9rem; color: var(--text-muted); line-height: 1.6;">
          <div><strong>Store Address:</strong> <?= e(mta_setting('store_address', 'Al-Quresh Phase 3, Sher Shah Road, Multan, Punjab, Pakistan')) ?></div>
          <div><strong>Direct Phone / WhatsApp:</strong> <a href="tel:+923070655275" style="color: var(--accent-strong);">0307-0655275</a> (Intl: +923070655275)</div>
          <div><a href="/author/muneeb-ahmad" style="color: var(--accent-strong); font-weight: 600; text-decoration: underline;">View Articles &amp; Author Bio &rarr;</a></div>
        </div>
      </div>
    </div>

    <h2 style="font-size: 1.5rem; margin: 2rem 0 1rem;">Customer First Guarantees</h2>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 0.5rem;">
      <li><strong>Order Confirmation &amp; Payment:</strong> Cash on Delivery (COD) is available across Pakistan. <?php if ((string)mta_setting('advance_payment_required', '1') === '1'): ?>A minimum advance payment of <strong><?= mta_money_precise(mta_setting('advance_minimum_amount', 100)) ?></strong> is required before dispatch.<?php else: ?>No advance payment is required by store policy.<?php endif; ?> The remaining order amount is payable upon parcel arrival.</li>
      <li><strong>Delivery Benefits:</strong> <?php $freeThreshold=(float)mta_setting('delivery_free_threshold',5000); ?><?= $freeThreshold > 0 ? 'Free delivery on orders of ' . mta_money_precise($freeThreshold) . ' or more, and 100% free delivery on your second order.' : 'Free delivery on your second order.' ?></li>
      <li><strong>Multan Local Rates:</strong> Customers in Multan receive local delivery for <?= mta_money_precise(mta_setting('delivery_multan_charge', 100)) ?> or can opt for direct store pickup.</li>
      <li><strong>3-Day Checking Warranty:</strong> Defective items are replaced promptly without hassle under our 72-hour inspection window.</li>
    </ul>
  </div>
</div>
