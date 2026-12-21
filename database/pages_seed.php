<?php
/**
 * Policy pages. Used by seed.php on a fresh install and by includes/Upgrade.php on a live site
 * (which replaces only the pages that still hold an older text of ours, never one edited in the admin).
 * Tokens like {{store_email}} are replaced from Settings when the page is served. The effective date and
 * version live in their own columns, so they are not part of the text.
 */
$pages = [];

$pages[] = ['privacy-policy', 'Privacy Policy', <<<HTML
<p>This Privacy Policy explains how {{legal_name}}, operating the SHE IGNITES brand ("SHE IGNITES", "we", "us" or "our"), collects, uses, stores and shares personal information when you visit our website, place an order or contact us.</p>
<h3>Information we collect</h3>
<ul>
<li><strong>Contact and account details:</strong> your name, email address, mobile number and account sign-in details.</li>
<li><strong>Addresses:</strong> your billing and shipping addresses and any delivery instructions.</li>
<li><strong>Orders:</strong> the items you buy, your order history, and your return, exchange and refund requests, including photos you choose to send with them.</li>
<li><strong>Payment-related information:</strong> transaction details such as the amount, payment status and payment reference. Payments are processed by third-party payment providers (Cashfree Payments, Razorpay). We do not store your full card or banking credentials on our own systems.</li>
<li><strong>Support messages:</strong> the questions, feedback and other information you send us.</li>
<li><strong>Technical information:</strong> your IP address, browser and device information, website usage data, and cookies or similar technologies, subject to applicable consent requirements.</li>
</ul>
<h3>How we use information</h3>
<ul>
<li>To process your orders and payments.</li>
<li>To arrange delivery and provide tracking.</li>
<li>To manage returns, exchanges and refunds.</li>
<li>To answer questions, provide customer support and send important order or policy updates.</li>
<li>To keep the website secure, prevent fraud, fix problems and improve our products and services.</li>
<li>To send promotional messages only where permitted and, where required, with your consent. You may opt out of marketing communications at any time.</li>
</ul>
<h3>When we share information</h3>
<p>We share only the information needed with:</p>
<ul>
<li>website hosting and e-commerce service providers;</li>
<li>payment gateways;</li>
<li>Shiprocket and its courier partners, so that your order can be delivered or collected;</li>
<li>analytics providers;</li>
<li>customer-support service providers;</li>
<li>professional advisers, such as accountants and lawyers; and</li>
<li>government, regulatory or law-enforcement authorities where the law requires it.</li>
</ul>
<p>Service providers may use the information only for the services for which it is shared and must apply appropriate safeguards.</p>
<h3>Cookies and similar technologies</h3>
<p>Our website uses essential cookies for checkout, security and website functionality, and may use optional analytics or advertising cookies where enabled. We also count visits to our own website (pages viewed, the site you came from, device type) in a form that does not name you. Your order is connected to your visit only if you accept analytics cookies. You can control cookies through your browser settings.</p>
<h3>Location lookup at checkout</h3>
<p>If you choose “Detect my location”, your browser asks for permission and then shares your approximate coordinates with us once, so we can fill in your city, state and PIN code. The coordinates are sent to a mapping service (OpenStreetMap) to find the address and are not stored with your account. You can always type your address instead.</p>
<h3>Security and how long we keep information</h3>
<p>We use reasonable safeguards designed to protect personal information. No online system can be guaranteed completely secure. We keep information only for as long as reasonably necessary for order fulfilment, customer support, legal, tax, accounting and dispute-resolution purposes.</p>
<h3>Your choices</h3>
<p>You may contact us to request access to, correction of or deletion of your personal information, to withdraw consent where processing is based on consent, or to raise a privacy concern, subject to applicable law and records we are legally required to keep.</p>
<h3>Children</h3>
<p>Our website is intended for adults purchasing products for themselves or others. If you believe a child has provided personal information without appropriate authorisation, contact us.</p>
<h3>Contact and grievance details</h3>
<p>Privacy contact / Grievance Officer: {{grievance_officer}}<br>{{contact_lines}}<br>Business address: {{store_address}}</p>
HTML];

$pages[] = ['return-exchange-refund-policy', 'Return, Exchange & Refund Policy', <<<HTML
<p>At SHE IGNITES, we want you to feel confident in your purchase. This policy applies to purchases made directly through {{site_url}}. Marketplace purchases may be subject to the relevant marketplace process and policy.</p>
<h3>{{return_window_days}}-day request window</h3>
<p>You can request a return or exchange within {{return_window_days}} calendar days from the date your order is delivered.</p>
<h3>How to request</h3>
<ol>
<li>Open your order from <strong>My account → Orders</strong>, or from <a href="/track">Track my order</a> if you checked out as a guest.</li>
<li>Choose <strong>Return or exchange</strong>, pick the items and tell us the reason. You can add photos.</li>
<li>We review the request and tell you by email whether it is approved and what happens next.</li>
</ol>
<p>You can also contact us at {{contact_options}} with your order number, the item name, the reason and supporting photographs where relevant.</p>
<h3>Condition of returned items</h3>
<p>For a change-of-mind return or a size exchange:</p>
<ul>
<li>the product must be unused, unworn, unwashed and undamaged;</li>
<li>the original tags, labels and packaging must be intact; and</li>
<li>products with stains, odour, or makeup, deodorant or perfume marks, or signs of wear, washing or alteration, may be declined after inspection.</li>
</ul>
<p>For hygiene and product care, please try on activewear over your own undergarments, and do not remove the tags or any protective hygiene elements until you have decided to keep the item.</p>
<h3>Damaged, defective, wrong or materially different items</h3>
<p>If an item arrives damaged, defective, incorrect or materially different from its description, contact us as soon as possible with clear photographs or a video and your order details. We will assess the issue and arrange an appropriate remedy, which may include replacement, exchange or refund as required by applicable law. Nothing in this policy limits rights that cannot legally be excluded.</p>
<h3>Exchanges</h3>
<p>Exchanges are subject to stock availability. If the requested size or item is unavailable, we will contact you to discuss an available alternative or a refund, as applicable. A new order may be required where an exchange cannot be processed directly.</p>
<h3>Return pickup and shipping costs</h3>
<ul>
<li>Where reverse pickup is available, we may arrange collection through our logistics partner. If it is not available at your PIN code, we will send you return instructions.</li>
<li><strong>Change of mind:</strong> {{return_shipping_text}}</li>
<li><strong>Wrong, damaged or defective item:</strong> SHE IGNITES will arrange the return or reimburse reasonable return shipping.</li>
</ul>
<h3>Refunds</h3>
<ul>
<li>Approved refunds go to the original payment method where possible, or through another lawful method agreed with you, such as UPI or bank transfer for cash-on-delivery orders.</li>
<li>We aim to initiate an approved refund within {{refund_days}} business days after the returned item is received and inspected.</li>
<li>Your bank, card issuer or payment provider may need additional time to credit the amount.</li>
<li>The original shipping and cash-on-delivery charges are not refunded for a change-of-mind return. If your whole order was wrong, damaged or defective, they are refunded in full.</li>
</ul>
<h3>Items not eligible for change-of-mind return</h3>
<p>A change-of-mind return or exchange may be declined for items that are used, washed, damaged by the customer, altered, missing original tags or packaging, or requested after the {{return_window_days}}-day window. These exclusions do not apply where a remedy is required by law for defective, damaged, incorrect, deficient or misdescribed goods.</p>
<h3>Grievance contact</h3>
<p>{{grievance_officer}}<br>{{contact_lines}}<br>{{store_address}}</p>
HTML];

$pages[] = ['shipping-delivery-policy', 'Shipping & Delivery Policy', <<<HTML
<p>SHE IGNITES delivers within India only, through Shiprocket and its available courier partners. The courier and serviceability may vary by destination.</p>
<h3>Where we deliver</h3>
<p>We deliver to serviceable PIN codes across India. Enter your PIN code on a product page or at checkout to see whether we can deliver to you.</p>
<h3>Order processing</h3>
<p>Orders are normally processed within {{processing_days}} business days after successful order confirmation, excluding Sundays and public holidays. During launches, promotions or high-volume periods, processing may take longer. If there is a material delay, we will make reasonable efforts to inform you.</p>
<h3>Delivery estimate</h3>
<p>Delivery generally takes {{delivery_days}} business days after dispatch for most destinations in India. This is an estimate, not a guaranteed delivery date. Remote locations, courier capacity, weather, public holidays, operational disruptions and other circumstances may affect delivery.</p>
<h3>Shipping charges</h3>
<ul>
<li>Any shipping charge is shown at checkout before you place the order.</li>
<li>{{free_shipping_text}}</li>
<li>Any cash-on-delivery charge, express delivery fee or special handling fee is also shown separately before you place the order.</li>
</ul>
<h3>Tracking</h3>
<p>Once your order is dispatched, we share tracking details by email, SMS or another contact method you provided at checkout. You can also use <a href="/track">Track my order</a>. Tracking updates are provided by the courier partner and may take time to refresh.</p>
<h3>Incorrect address, failed delivery and delays</h3>
<p>Please check your delivery address and phone number carefully before placing an order. If a parcel is returned to us because of an incorrect or incomplete address, repeated failed delivery attempts or refusal to accept delivery, we will contact you to discuss next steps. Any additional shipping charge will be disclosed before it is applied and will be subject to applicable law.</p>
<h3>International shipping</h3>
<p>International shipping is not available at launch. SHE IGNITES may introduce international delivery in the future after confirming courier availability, export documentation, customs duties and taxes, payment processing, delivery timelines and country-specific restrictions. The website will be updated before international orders are accepted.</p>
<h3>Contact</h3>
<p>{{contact_lines}}</p>
HTML];

$pages[] = ['cancellation-policy', 'Cancellation Policy', <<<HTML
<h3>How to cancel</h3>
<p>You can cancel from <strong>My account → Orders</strong>, or from <a href="/track">Track my order</a>, while your order is still being processed. You can also contact us at {{contact_options}} as soon as possible with your order number.</p>
<h3>Before dispatch</h3>
<p>We will make reasonable efforts to cancel the order. If payment has already been collected and the cancellation is accepted, the refund will be initiated to the original payment method where possible.</p>
<h3>After dispatch</h3>
<p>Once an order has been dispatched it normally cannot be cancelled. You may contact us for assistance. Any return will be handled under the <a href="/pages/return-exchange-refund-policy">Return, Exchange &amp; Refund Policy</a> and applicable law.</p>
<h3>If we cancel your order</h3>
<p>If an item is unavailable or we cannot fulfil your order, we will cancel it and refund any amount you paid for the cancelled item.</p>
<h3>Refund time</h3>
<p>After an accepted cancellation, the refund usually reaches you within {{refund_days}} business days from initiation, subject to the payment provider or bank.</p>
HTML];

$pages[] = ['product-quality-warranty-policy', 'Product Quality & Warranty Policy', <<<HTML
<h3>Warranty</h3>
<p>SHE IGNITES does not currently offer a separate voluntary or extended product warranty unless a specific product page or written confirmation states otherwise. This does not affect any rights or remedies available to you under applicable consumer law.</p>
<h3>If something is wrong with your product</h3>
<p>If you receive a product that is defective, damaged, incorrect or materially different from its description, contact us at {{contact_options}} with your order number and supporting photographs or a video. We will review the issue and provide an appropriate remedy as required by applicable consumer law.</p>
<h3>What is not a manufacturing defect</h3>
<ul>
<li>Normal wear and tear.</li>
<li>Damage caused by improper washing or care.</li>
<li>Accidental damage.</li>
<li>Alterations.</li>
<li>Misuse.</li>
</ul>
<h3>Garment care</h3>
<p>Please follow the care instructions on the product page and on the garment label. Washing, drying or ironing a garment differently can damage the fabric, colour and fit.</p>
HTML];

$pages[] = ['terms-conditions', 'Terms & Conditions', <<<HTML
<p>This website is operated by {{legal_name}} (GSTIN {{gstin}}), {{store_address}}. By using this website or placing an order you agree to these terms, our <a href="/pages/privacy-policy">Privacy Policy</a> and the policies linked in the footer.</p>
<h3>Using this website</h3>
<p>Please give accurate contact and delivery details, keep your account password private, and do not misuse the website or attempt to disrupt it.</p>
<h3>Products, pricing and GST</h3>
<p>All prices are in Indian Rupees and are inclusive of GST at the applicable rate. A GST tax invoice is issued for every order and is available from your order page. Product colours may vary slightly from screen images.</p>
<h3>Orders and payment</h3>
<p>An order is confirmed only after successful payment, or after confirmation for cash on delivery. All charges are shown before you place the order. We may cancel an order where a product is unavailable, a price or description error occurred, or we suspect fraud; any amount paid will be refunded.</p>
<h3>Delivery, cancellation and returns</h3>
<p>We deliver within India only. Delivery, cancellations, returns, exchanges and refunds follow our <a href="/pages/shipping-delivery-policy">Shipping &amp; Delivery Policy</a>, <a href="/pages/cancellation-policy">Cancellation Policy</a> and <a href="/pages/return-exchange-refund-policy">Return, Exchange &amp; Refund Policy</a>. Product quality is covered by our <a href="/pages/product-quality-warranty-policy">Product Quality &amp; Warranty Policy</a>.</p>
<h3>Trademark and content</h3>
<p>SHE IGNITES is a brand of {{legal_name}}. Trademark application in process. Content, designs and imagery on this website may not be reproduced without permission.</p>
<h3>Changes to these terms</h3>
<p>We may update these terms and our policies. The version that applies to your order is the one in effect when you place it. Each policy page shows the date it takes effect.</p>
<h3>Governing law</h3>
<p>These terms are governed by the laws of India. Courts at New Delhi have exclusive jurisdiction, subject to applicable consumer-protection law.</p>
<h3>Contact</h3>
<p>{{contact_lines}}<br>{{store_address}}</p>
HTML];
