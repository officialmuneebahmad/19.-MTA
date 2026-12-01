<?php $adminPath = mta_admin_path(); $queryState = $_GET; unset($queryState['page']); ?>
<section class="module-intro"><div><p class="eyebrow">FULFILLMENT</p><h2>Orders</h2><p>Review customer details, payment method, delivery status, and next actions.</p></div><a class="btn btn-secondary" href="<?= e($adminPath) ?>/whatsapp-orders">WhatsApp inquiries</a></section>
<section class="module-metrics" aria-label="Order search results"><div><span>Matching orders</span><strong><?= number_format((int)$pagination['total']) ?></strong></div><div><span>Current page</span><strong><?= (int)$pagination['page'] ?> / <?= (int)$pagination['total_pages'] ?></strong></div><div><span>Order history</span><strong>Retained by default</strong></div></section>
<section class="module-card">
  <form action="<?= e($adminPath) ?>/orders" method="GET" class="module-filter-grid order-filters">
    <label class="filter-search">Search order, customer, or phone<input type="search" name="q" value="<?= e($search) ?>" placeholder="Order number, name, phone"></label>
    <label>Status<select name="status"><option value="">All statuses</option><?php foreach (['pending','confirmed','dispatched','delivered','cancelled','returned'] as $value): ?><option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(ucfirst($value)) ?></option><?php endforeach; ?></select></label>
    <label>Payment method<select name="payment_method"><option value="">All methods</option><?php foreach ($paymentMethods as $method): $value = (string)$method['payment_method']; ?><option value="<?= e($value) ?>" <?= $paymentMethod === $value ? 'selected' : '' ?>><?= e(strtoupper(str_replace('_',' ',$value))) ?></option><?php endforeach; ?></select></label>
    <label>From date<input type="date" name="date_from" value="<?= e($dateFrom) ?>"></label><label>To date<input type="date" name="date_to" value="<?= e($dateTo) ?>"></label>
    <label>Sort<select name="sort"><option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option><option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option><option value="total_high" <?= $sort === 'total_high' ? 'selected' : '' ?>>Highest total</option><option value="total_low" <?= $sort === 'total_low' ? 'selected' : '' ?>>Lowest total</option></select></label>
    <div class="filter-actions"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-secondary" href="<?= e($adminPath) ?>/orders">Clear</a></div>
  </form>
  <div id="bulkActionsBar" class="bulk-actions-bar"><strong id="selectedCountText">0 orders selected</strong><div><button type="button" id="btnBulkDelete" class="btn btn-danger btn-sm">Permanently delete selected</button><button type="button" id="btnCancelSelection" class="btn btn-secondary btn-sm">Clear selection</button></div></div>
  <form id="bulkDeleteForm" action="<?= e($adminPath) ?>/orders/bulk-delete" method="POST" hidden><?= mta_csrf_field() ?><div id="bulkDeleteInputs"></div></form>
  <div class="table-scroll-hint mobile-only"><span>Swipe horizontally to review order details and actions.</span></div>
  <div class="module-table-wrap"><table class="module-table"><thead><tr><th><input type="checkbox" id="selectAllOrders" aria-label="Select all orders on this page"></th><th>Order</th><th>Customer</th><th>Order total</th><th>Payment</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead><tbody>
  <?php if (!$orders): ?><tr><td colspan="8"><div class="module-empty"><strong>No orders match these filters</strong><span>Try a wider date range or clear one of the filters.</span></div></td></tr><?php endif; ?>
  <?php foreach ($orders as $o): $statusClass = match((string)$o['status']) {'delivered'=>'badge-success','dispatched'=>'badge-info','confirmed'=>'badge-info','cancelled'=>'badge-danger',default=>'badge-warning'}; ?>
    <tr><td><input type="checkbox" class="order-select-cb" value="<?= (int)$o['id'] ?>" aria-label="Select order <?= e($o['order_number']) ?>"></td>
      <td><a class="entity-primary" href="<?= e($adminPath) ?>/orders/<?= (int)$o['id'] ?>"><?= e($o['order_number']) ?></a><?php if (!empty($o['is_second_order'])): ?><small class="cell-subtext">Repeat customer</small><?php endif; ?></td>
      <td><strong><?= e($o['customer_name']) ?></strong><small class="cell-subtext"><a href="tel:<?= e($o['customer_phone']) ?>"><?= e($o['customer_phone']) ?></a> Â· <?= e($o['city']) ?></small></td>
      <td><strong><?= mta_money($o['total']) ?></strong><small class="cell-subtext">Subtotal <?= mta_money($o['subtotal']) ?> Â· Delivery <?= (float)$o['delivery_charge'] <= 0 ? 'Free' : mta_money($o['delivery_charge']) ?></small></td>
      <td><?= e(strtoupper(str_replace('_',' ',(string)$o['payment_method']))) ?><?php if (!empty($o['advance_verified_at'])): ?><small class="cell-subtext">Advance verified</small><?php endif; ?></td>
      <td><span class="badge <?= $statusClass ?>"><?= e(ucfirst((string)$o['status'])) ?></span></td>
      <td><?= e(date('d M Y, h:i A', strtotime($o['created_at']))) ?></td>
      <td class="table-actions"><a class="btn btn-secondary btn-sm" href="<?= e($adminPath) ?>/orders/<?= (int)$o['id'] ?>">Details</a><a class="btn btn-quiet btn-sm" href="<?= e($adminPath) ?>/orders/<?= (int)$o['id'] ?>/invoice" target="_blank" rel="noopener">Invoice</a><form action="<?= e($adminPath) ?>/orders/<?= (int)$o['id'] ?>/delete" method="POST" onsubmit="return mtaConfirmTwice('Permanently delete order <?= e($o['order_number']) ?>?', 'The order and its item snapshots will be removed. A deletion audit event is retained. This cannot be undone.');"><?= mta_csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Delete</button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if ($pagination['total_pages'] > 1): ?><nav class="module-pagination admin-pagination-bar" aria-label="Order pages"><span>Page <?= (int)$pagination['page'] ?> of <?= (int)$pagination['total_pages'] ?> Â· <?= number_format((int)$pagination['total']) ?> orders</span><div><?php if ($pagination['page'] > 1): $prev = $queryState; $prev['page'] = $pagination['page'] - 1; ?><a class="btn btn-secondary btn-sm" href="<?= e($adminPath) ?>/orders?<?= e(http_build_query($prev)) ?>">Previous</a><?php endif; ?><?php if ($pagination['page'] < $pagination['total_pages']): $next = $queryState; $next['page'] = $pagination['page'] + 1; ?><a class="btn btn-secondary btn-sm" href="<?= e($adminPath) ?>/orders?<?= e(http_build_query($next)) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const all = document.getElementById('selectAllOrders'); const checks = Array.from(document.querySelectorAll('.order-select-cb'));
  const bar = document.getElementById('bulkActionsBar'); const count = document.getElementById('selectedCountText');
  const sync = function () { const selected = checks.filter(function (item) { return item.checked; }); bar.style.display = selected.length ? 'flex' : 'none'; count.textContent = selected.length + ' order' + (selected.length === 1 ? '' : 's') + ' selected'; };
  if (all) all.addEventListener('change', function () { checks.forEach(function (item) { item.checked = all.checked; }); sync(); });
  checks.forEach(function (item) { item.addEventListener('change', sync); });
  const clear = document.getElementById('btnCancelSelection'); if (clear) clear.addEventListener('click', function () { checks.forEach(function (item) { item.checked = false; }); all.checked = false; sync(); });
  const bulk = document.getElementById('btnBulkDelete'); if (bulk) bulk.addEventListener('click', function () {
    const selected = checks.filter(function (item) { return item.checked; }); if (!selected.length) return;
    if (!window.mtaConfirmTwice('Permanently delete ' + selected.length + ' selected orders?', 'This removes selected order and item snapshots. Audit events are retained. This cannot be undone.')) return;
    const target = document.getElementById('bulkDeleteInputs'); target.replaceChildren(); selected.forEach(function (item) { const input = document.createElement('input'); input.type = 'hidden'; input.name = 'order_ids[]'; input.value = item.value; target.appendChild(input); });
    document.getElementById('bulkDeleteForm').submit();
  });
});
</script>
