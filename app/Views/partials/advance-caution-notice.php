<?php
/**
 * Multan Tech Accessories — Advance Booking Security Notice
 * Red box with caution sign
 */
$isCompact = !empty($isCompact);
$advanceRequired = (string)mta_setting('advance_payment_required', '1') === '1';
$advanceMinimum = (float)mta_setting('advance_minimum_amount', 100);
?>
<?php if ($isCompact): ?>
  <div class="advance-caution-inline" role="alert">
    <span class="advance-caution-icon" style="font-size: 1.15rem;">&#9888;&#65039;</span>
    <span><strong><?= $advanceRequired ? ($advanceMinimum > 0 ? mta_money_precise($advanceMinimum) . ' advance payment is required before dispatch.' : 'An advance payment is required before dispatch; confirm the amount with our team.') : 'Advance payment is optional; Cash on Delivery is accepted.' ?></strong></span>
  </div>
<?php else: ?>
  <div class="advance-caution-box" role="alert">
    <div class="advance-caution-icon">&#9888;&#65039;</div>
    <div class="advance-caution-content">
      <div class="advance-caution-title">
        <?= $advanceRequired ? ($advanceMinimum > 0 ? mta_money_precise($advanceMinimum) . ' Advance Payment Required Before Dispatch' : 'Advance Payment Required Before Dispatch') : 'Advance Payment Is Optional' ?>
      </div>
      <div class="advance-caution-desc">
        <?php if ($advanceRequired): ?>To confirm and reserve your order, <?php if ($advanceMinimum > 0): ?>at least <strong><?= mta_money_precise($advanceMinimum) ?></strong><?php else: ?>an advance amount confirmed with our team<?php endif; ?> must be paid via JazzCash, EasyPaisa, or Bank Transfer before dispatch. The remaining amount is payable per your selected delivery arrangement (Cash on Delivery upon parcel arrival).<?php else: ?>No advance payment is required by store policy. Cash on Delivery is accepted; any voluntary advance will reduce the balance collected on delivery.<?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

