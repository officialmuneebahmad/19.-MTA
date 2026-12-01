<?php
/**
 * Multan Tech Accessories — Privacy Policy View
 * Transparent, AdSense-ready policy aligned with actual site implementation & Google Consent Mode v2
 */
?>
<div class="container" style="padding: 2rem 1.25rem; max-width: 880px;">
  <?php require MTA_APP . '/Views/partials/breadcrumb.php'; ?>

  <h1 class="page-title" style="font-size: 2.25rem; font-weight: 800; margin: 1rem 0 0.5rem;">Privacy Policy</h1>
  <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 2rem;">
    <strong>Effective Date:</strong> November 11, 2026 &bull; <strong>Last Updated:</strong> November 11, 2026 &bull; <strong>Website:</strong> https://multantech.pk/
  </p>

  <div style="font-size: 1rem; line-height: 1.8; color: var(--text);">

    <p style="margin-bottom: 1.5rem;">
      Welcome to <strong>Multan Tech Accessories</strong> (&ldquo;MTA&rdquo;, &ldquo;we&rdquo;, &ldquo;our&rdquo;, or &ldquo;us&rdquo;), operated from Al-Quresh Phase 3, Sher Shah Road, Multan, Punjab, Pakistan (founded by Muneeb Ahmad). This Privacy Policy explains clearly what information we collect when you visit <strong>https://multantech.pk/</strong>, browse our buying guides, contact us, or place an order, how that information is used, how cookies and Google services operate on our website, and what choices you have.
    </p>

    <div style="background: var(--surface-2); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem; margin-bottom: 2rem;">
      <strong style="display: block; margin-bottom: 0.4rem;">Your Privacy Preferences</strong>
      <p style="font-size: 0.92rem; color: var(--text-muted); margin: 0 0 0.75rem;">
        You can review or update your consent for Analytics and Advertising storage at any time without affecting essential shopping cart and checkout functionality.
      </p>
      <button type="button" class="btn btn-secondary btn-sm" data-open-cookie-settings>Manage Cookie Preferences</button>
    </div>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">1. Information We Collect</h2>
    <p style="margin-bottom: 0.75rem;">We collect information in two ways: details you provide directly to us, and technical data collected automatically by your browser or web server.</p>

    <h3 style="font-size: 1.1rem; font-weight: 700; margin: 1.25rem 0 0.5rem;">1.1 Personal Information Provided by Customers</h3>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.25rem; display: flex; flex-direction: column; gap: 0.45rem;">
      <li><strong>Order &amp; Delivery Details:</strong> Full name, mobile or WhatsApp number, delivery street address, city, postal/area details, ordered items, and optional delivery notes.</li>
      <li><strong>Advance Payment Verification:</strong> <?php if ((string)mta_setting('advance_payment_required', '1') === '1'): ?>When you pay the configured advance (minimum <?= mta_money_precise(mta_setting('advance_minimum_amount', 100)) ?>) via JazzCash, EasyPaisa, or bank transfer, we record the payment amount and transaction reference for order verification.<?php else: ?>If you voluntarily pay an advance via JazzCash, EasyPaisa, or bank transfer, we record the payment amount and transaction reference for order verification.<?php endif; ?> We do not collect or store full bank PINs or card credentials on our website.</li>
      <li><strong>Support &amp; Inquiry Submissions:</strong> Name, phone number, email address (where provided), and message contents submitted through our <a href="/contact" style="color: var(--accent-strong); text-decoration: underline;">Contact Us</a> form or sent via WhatsApp.</li>
    </ul>

    <h3 style="font-size: 1.1rem; font-weight: 700; margin: 1.25rem 0 0.5rem;">1.2 Automatically Collected Information</h3>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 0.45rem;">
      <li><strong>Device &amp; Connection Telemetry:</strong> IP address, browser type and version, operating system, screen/device category, referring URL, pages viewed, search queries on the store, and date/time stamps recorded in standard web server and security logs.</li>
      <li><strong>Cookies &amp; Browser Storage:</strong> Session cookies, CSRF security tokens, cart session identifiers, display theme preference (<code>mta_theme</code>), and your saved consent choices (<code>mta_cookie_consent_v2</code> and <code>mta_cookie_consent</code>).</li>
    </ul>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">2. How We Use Customer Information</h2>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 0.5rem;">
      <li><strong>Order Confirmation &amp; Fulfillment:</strong> Preparing parcels, verifying any applicable advance payment, calculating the remaining payable Cash on Delivery (COD) balance, and generating invoices and tracking references.</li>
      <li><strong>Customer Support &amp; Warranty Handling:</strong> Responding to compatibility questions, confirming delivery schedules, and reviewing requests under our 3-day checking warranty.</li>
      <li><strong>Security &amp; Abuse Prevention:</strong> Protecting checkout, contact forms, and administrative endpoints via CSRF tokens, rate limiting, and IP-based abuse checks.</li>
      <li><strong>Site Improvement &amp; Measurement:</strong> Measuring aggregate store traffic and guide readership when you grant Analytics consent.</li>
    </ul>
    <p style="margin-bottom: 1.5rem;">
      We do <strong>not</strong> sell or rent your personal contact details, phone numbers, or purchase history to third-party data brokers or external telemarketers.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">3. Order Processing and Delivery Partners</h2>
    <p style="margin-bottom: 1.5rem;">
      To dispatch your order across Pakistan, we share only the delivery details required for shipment&mdash;such as recipient name, contact phone number, delivery address, city, order reference, and remaining COD amount&mdash;with third-party courier and logistics services (such as Trax, Leopards Courier, PostEx, TCS, or local Multan dispatch riders). These partners receive your details strictly for parcel delivery and COD collection. Product catalog specifications and pricing originate from supplier/distributor feeds without disclosing customer personal records to catalog suppliers.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">4. WhatsApp and Direct Communication</h2>
    <p style="margin-bottom: 1.5rem;">
      Our storefront allows you to inquire or request order assistance via WhatsApp (<strong>0307-0655275</strong>). When you open a WhatsApp chat or submit our on-site order/WhatsApp inquiry details, messages are transmitted over Meta&rsquo;s WhatsApp platform in accordance with WhatsApp&rsquo;s own privacy policy, and relevant order details are logged in our store order records for fulfillment and support.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">5. Cookies and Similar Technologies</h2>
    <p style="margin-bottom: 1rem;">
      Our website uses essential first-party cookies and browser storage (<code>localStorage</code>) so core e-commerce features work reliably. Optional Analytics and Advertising storage remain <strong>denied by default</strong> unless you actively accept them through our cookie banner or Privacy Preference Center.
    </p>
    <p style="margin-bottom: 1.5rem;">
      For a complete table of cookies, local storage keys, retention durations, and management controls, please read our <a href="/cookie-policy" style="color: var(--accent-strong); font-weight: 600; text-decoration: underline;">Cookie Policy</a>.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">6. Google Tag Manager, Google Analytics 4 &amp; Consent Mode v2</h2>
    <p style="margin-bottom: 1rem;">
      We use Google Tag Manager (container ID <code>GTM-NSR7DDL8</code>) configured with <strong>Google Consent Mode v2</strong>. On every page load, default consent signals (<code>analytics_storage</code>, <code>ad_storage</code>, <code>ad_user_data</code>, and <code>ad_personalization</code>) are initialized as <code>denied</code> unless you have previously saved consent in <code>mta_cookie_consent_v2</code>.
    </p>
    <p style="margin-bottom: 1.5rem;">
      Only if you grant consent for <strong>Analytics Cookies</strong> does <code>analytics_storage</code> update to <code>granted</code> so Google Analytics can use first-party analytics cookies (such as <code>_ga</code>) to measure aggregate traffic, popular buying guides, and device categories. When denied, analytics storage remains disabled.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">7. Google AdSense, Third-Party Advertising, Identifiers &amp; Web Beacons</h2>
    <p style="margin-bottom: 1rem;">
      <strong>Current Status:</strong> <strong>multantech.pk</strong> integrates the Google AdSense script (Publisher ID: <code>ca-pub-6011306066788565</code>) for site verification and Google AdSense advertising. Ad personalization and advertising storage signals remain <strong>denied by default</strong> under Google Consent Mode v2 unless you grant Advertising consent in our Privacy Preference Center.
    </p>
    <p style="margin-bottom: 1rem;">
      Through our Google AdSense integration and third-party advertising partners:
    </p>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.25rem; display: flex; flex-direction: column; gap: 0.5rem;">
      <li>Third-party vendors, including Google, use cookies, web beacons, pixels, and device or browser identifiers to serve ads based on a user&rsquo;s prior visits to <strong>https://multantech.pk/</strong> or other websites on the Internet.</li>
      <li>Google&rsquo;s use of advertising cookies (such as <code>__gads</code>, <code>__gpi</code>, or <code>IDE</code>) enables it and its partners to serve ads to visitors based on their visits to this site and/or other sites across the web, subject to your consent choices under Google Consent Mode v2 (<code>ad_storage</code>, <code>ad_user_data</code>, and <code>ad_personalization</code>).</li>
      <li>Third-party ad servers or ad networks may automatically receive your IP address when an ad unit or embedded web beacon is loaded, in order to measure ad effectiveness or prevent invalid traffic. Multan Tech Accessories does not control third-party cookies set by external ad networks once loaded.</li>
    </ul>

    <h3 style="font-size: 1.1rem; font-weight: 700; margin: 1.25rem 0 0.5rem;">7.1 Advertising Personalization &amp; User Choices</h3>
    <ul style="margin-left: 1.5rem; margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 0.45rem;">
      <li><strong>On-Site Consent Control:</strong> Use the &ldquo;Manage Cookie Preferences&rdquo; button above to enable or disable optional <em>Advertising Cookies</em> and <em>Analytics Cookies</em> at any time.</li>
      <li><strong>Google Ads Settings:</strong> You can opt out of personalized advertising by visiting <a href="https://adssettings.google.com/" target="_blank" rel="noopener noreferrer" style="color: var(--accent-strong); text-decoration: underline;">https://adssettings.google.com/</a>.</li>
      <li><strong>How Google Uses Partner Site Data:</strong> To learn how Google uses information from sites or apps that use its services, visit <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener noreferrer" style="color: var(--accent-strong); text-decoration: underline;">https://policies.google.com/technologies/partner-sites</a>.</li>
      <li><strong>Browser Controls:</strong> You may also clear or block third-party cookies directly through your browser settings. Note that disabling essential first-party cookies may interfere with shopping cart persistence or checkout form security.</li>
    </ul>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">8. Data Retention &amp; Security Measures</h2>
    <p style="margin-bottom: 1.5rem;">
      Our website uses HTTPS (TLS) encryption in transit, CSRF request validation, rate-limited form submissions, and authenticated administrative access controls to help protect customer records. While no website or internet transmission can guarantee absolute security, we take reasonable technical and operational measures to safeguard data stored by the store. Order invoices, payment reference logs, and delivery records are retained only as long as reasonably necessary for order completion, our 3-day checking warranty, accounting, and legal recordkeeping. Contact inquiries and technical logs are retained only as long as needed for support and security diagnostics.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">9. Children&rsquo;s Privacy</h2>
    <p style="margin-bottom: 1.5rem;">
      <strong>multantech.pk</strong> is a general tech accessories store and informational guide platform intended for adult shoppers and general consumers. We do not knowingly collect personal information from children under 13 years of age (or the applicable age of digital consent in your jurisdiction). If you are a parent or guardian and believe a child has submitted personal details through our store or contact form, please contact us so we can review and remove that information promptly.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">10. Your Privacy Rights &amp; Choices</h2>
    <p style="margin-bottom: 1.5rem;">
      You may contact us at any time to inquire about personal contact or order details you have submitted, request correction of inaccurate shipping or contact information, request deletion of optional support messages (where not required for completed financial or courier records), or withdraw previously granted optional cookie consent via our Preference Center.
    </p>

    <h2 style="font-size: 1.4rem; margin: 2rem 0 0.75rem;">11. Updates to This Policy &amp; Contact Information</h2>
    <p style="margin-bottom: 1rem;">
      We may update this Privacy Policy periodically when our store features, analytics settings, Google AdSense integration status, or applicable legal disclosures change. Any revision will be posted on this page with an updated &ldquo;Last Updated&rdquo; date at the top.
    </p>
    <div style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 1.25rem;">
      <p style="margin: 0 0 0.4rem;"><strong>Multan Tech Accessories (multantech.pk)</strong></p>
      <p style="margin: 0 0 0.3rem; color: var(--text-muted); font-size: 0.95rem;">Address: Al-Quresh Phase 3, Sher Shah Road, Multan, Punjab, Pakistan</p>
      <p style="margin: 0 0 0.3rem; color: var(--text-muted); font-size: 0.95rem;">Phone / WhatsApp: <a href="tel:+923070655275" style="color: var(--accent-strong); font-weight: 600;">0307-0655275</a></p>
      <p style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">Contact Page: <a href="/contact" style="color: var(--accent-strong); font-weight: 600;">https://multantech.pk/contact</a></p>
    </div>

  </div>
</div>
