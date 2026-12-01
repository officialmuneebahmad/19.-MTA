<?php
/**
 * Multan Tech Accessories â€” Admin Sync View
 */
$adminPath = mta_admin_path();
$connectionTestMessages = [
  'missing_credentials' => 'Connection was not attempted: configure the supplier token in protected server settings.',
  'invalid_endpoint' => 'The configured endpoint is not the approved HTTPS supplier host. Check protected server settings.',
  'curl_unavailable' => 'PHP cURL is not enabled on this server.',
  'tls_certificate' => 'TLS certificate verification failed. Ask hosting support to update the trusted CA bundle.',
  'network_unavailable' => 'The supplier host could not be reached. Check DNS and outbound HTTPS access from this server.',
  'authentication_rejected' => 'The supplier rejected the configured credentials. Confirm the token and authorization format.',
  'redirect_rejected' => 'The supplier endpoint returned a redirect, which is blocked by the security policy. Confirm the approved endpoint.',
  'supplier_http_error' => 'The supplier returned an unsuccessful HTTP response. Check supplier status and configuration.',
  'invalid_response' => 'The supplier responded, but its body did not match the expected product feed format.',
  'request_failed' => 'Connection failed for an unexpected reason. Check the server log for the redacted diagnostic.',
];
$connectionTestMessage = $connectionTestMessages[$connectionTest ?? ''] ?? null;
?>
<?php if ($connectionTestMessage !== null): ?>
  <div class="admin-card" role="status" style="border-left: 4px solid #DC2626;">
    <strong>Supplier API connection test:</strong> <?= e($connectionTestMessage) ?>
  </div>
<?php endif; ?>
<!-- Status Card -->
<div class="admin-card">
  <div class="admin-card-header" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
    <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
      <div class="admin-card-title">Supplier feed and catalog updates</div>
      <button type="button" onclick="window.location.reload();" class="btn btn-secondary btn-sm" title="Refresh Live Sync Status">
        ðŸ”„ Refresh
      </button>
    </div>
    <div class="sync-header-actions">
      <form action="<?= e($adminPath) ?>/sync/test" method="POST" style="margin: 0;">
        <?= mta_csrf_field() ?>
        <button type="submit" class="btn btn-secondary" title="Test Computer Zone API handshake and outbound IP">
          ðŸ” Test API Connection
        </button>
      </form>
      <form action="<?= e($adminPath) ?>/sync/trigger" method="POST" style="margin: 0;">
        <?= mta_csrf_field() ?>
        <button type="submit" class="btn btn-primary" title="Fetch live product updates from Computer Zone API">
          âš¡ Run Live Supplier Sync Now
        </button>
      </form>
    </div>
  </div>

  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    <div style="background: var(--admin-surface-2, #343432); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--admin-card-border);">
      <div style="font-size: 0.8rem; text-transform: uppercase; color: var(--admin-text-muted); font-weight: 700;">Catalog Total</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: var(--admin-text); margin-top: 0.25rem;"><?= $catalogCount ?></div>
      <div style="font-size: 0.75rem; color: var(--admin-text-muted); margin-top: 0.25rem;">Current records, including inactive items</div>
    </div>

    <div style="background: var(--admin-surface-2, #343432); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--admin-card-border);">
      <div style="font-size: 0.8rem; text-transform: uppercase; color: var(--admin-text-muted); font-weight: 700;">Most recent feed count</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #0E7064; margin-top: 0.25rem;"><?= (int)($lastSync['feed_count'] ?? $lastSync['products_received'] ?? 0) ?></div>
      <div style="font-size: 0.75rem; color: var(--admin-text-muted); margin-top: 0.25rem;">From the latest recorded attempt</div>
    </div>

    <div style="background: var(--admin-surface-2, #343432); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--admin-card-border);">
      <div style="font-size: 0.8rem; text-transform: uppercase; color: var(--admin-text-muted); font-weight: 700;">Last Run Status</div>
      <div style="font-size: 1.4rem; font-weight: 800; color: <?= ($lastSync['status'] ?? '') === 'success' ? '#0E7064' : '#DC2626' ?>; margin-top: 0.25rem;">
        <?= strtoupper((string)($lastSync['status'] ?? 'NONE')) ?>
      </div>
      <div style="font-size: 0.75rem; color: var(--admin-text-muted); margin-top: 0.25rem;"><?= !empty($lastSync['finished_at']) ? date('d M Y, h:i:s A', strtotime($lastSync['finished_at'])) . ' PKT' : 'Never completed' ?></div>
    </div>

    <div style="background: var(--admin-surface-2, #343432); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--admin-card-border);">
      <div style="font-size: 0.8rem; text-transform: uppercase; color: var(--admin-text-muted); font-weight: 700;">Feed truncation guard</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #0E7064; margin-top: 0.25rem;">ACTIVE</div>
      <div style="font-size: 0.75rem; color: var(--admin-text-muted); margin-top: 0.25rem;">Suspiciously small feeds are rejected</div>
    </div>

    <div style="background: var(--admin-surface-2, #343432); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--admin-card-border);">
      <div style="font-size: 0.8rem; text-transform: uppercase; color: var(--admin-text-muted); font-weight: 700;">Last successful run</div>
      <div style="font-size: 1rem; font-weight: 800; color: var(--admin-text); margin-top: 0.5rem;"><?= !empty($lastSuccessful['finished_at']) ? e(date('d M Y, h:i A', strtotime($lastSuccessful['finished_at']))) . ' PKT' : 'No successful run recorded' ?></div>
      <div style="font-size: 0.75rem; color: var(--admin-text-muted); margin-top: 0.25rem;">Credentials <?= !empty($credentialsConfigured) ? 'configured; connection not yet tested' : 'not configured' ?></div>
    </div>
  </div>

  <?php $errMsg = $lastSync['error_message'] ?? $lastSync['error_log'] ?? null; ?>
  <?php if (!empty($errMsg)): ?>
    <div style="background: var(--status-rose-bg); border: 1px solid var(--status-rose-border); padding: 1rem 1.25rem; border-radius: 8px; font-size: 0.85rem; color: var(--status-rose-text); margin-top: 1rem;">
      <strong>Last Sync Error / Warning:</strong><br>
      <?= nl2br(e($errMsg)) ?>
    </div>
  <?php endif; ?>
</div>

<!-- Historical Runs Table -->
<div class="admin-card">
  <div class="admin-card-header">
    <div class="admin-card-title">Recent Sync Run History</div>
  </div>

  <div class="admin-table-responsive">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Run ID</th>
        <th>Start Time</th>
        <th>Status</th>
        <th>Received</th>
        <th>Inserted</th>
        <th>Updated</th>
        <th>Unchanged</th>
        <th>Skipped</th>
        <th>Deactivated</th>
        <th>Duration</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!empty($runs)): ?>
        <?php foreach ($runs as $r): ?>
          <?php 
            $dur = (!empty($r['finished_at']) && !empty($r['started_at'])) 
              ? max(0, strtotime($r['finished_at']) - strtotime($r['started_at'])) 
              : 0;
          ?>
          <tr>
            <td><code>#<?= (int)$r['id'] ?></code></td>
            <td style="font-size: 0.825rem; color: #666;">
              <?= date('d M Y, h:i:s A', strtotime($r['started_at'])) ?> PKT
            </td>
            <td>
              <span class="badge <?= $r['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>">
                <?= e($r['status']) ?>
              </span>
            </td>
            <td><strong><?= (int)($r['feed_count'] ?? $r['products_received'] ?? 0) ?></strong></td>
            <td style="color: #0E7064;">+<?= (int)($r['imported_count'] ?? $r['products_inserted'] ?? 0) ?></td>
            <td style="color: #D97706;">&Delta; <?= (int)($r['updated_count'] ?? $r['products_updated'] ?? 0) ?></td>
            <td style="color: #666;"><?= (int)($r['unchanged_count'] ?? $r['products_unchanged'] ?? 0) ?></td>
            <td style="color: #999;"><?= (int)($r['skipped_invalid'] ?? $r['products_skipped'] ?? 0) ?></td>
            <td style="color: #DC2626;"><?= (int)($r['deactivated_count'] ?? $r['products_deactivated'] ?? 0) ?></td>
            <td style="font-size: 0.825rem;"><?= $dur ?>s</td>
          </tr>
          <?php if (!empty($r['error_message'])): ?>
            <tr>
              <td colspan="10" style="background: #FFF5F5; color: #C53030; font-size: 0.8rem; padding: 0.5rem 1rem;">
                <strong>Error:</strong> <?= e($r['error_message']) ?>
              </td>
            </tr>
          <?php endif; ?>
          <?php $skippedDetails = json_decode((string)($r['log_details'] ?? '[]'), true); if (is_array($skippedDetails) && $skippedDetails): ?>
            <tr><td colspan="10"><details><summary>Invalid feed rows (<?= count($skippedDetails) ?> examples recorded)</summary><ul><?php foreach ($skippedDetails as $detail): ?><li>Feed row <?= (int)($detail['row'] ?? 0) ?><?= !empty($detail['supplier_id']) ? ' · Supplier ID ' . e($detail['supplier_id']) : '' ?>: <?= e($detail['reason'] ?? 'Invalid row') ?></li><?php endforeach; ?></ul></details></td></tr>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php else: ?>
        <tr>
          <td colspan="10" style="text-align: center; padding: 2rem; color: #777;">
            No sync runs recorded yet. Click "Run Synchronous Supplier Sync Now" above to start the initial import.
          </td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
</div>
