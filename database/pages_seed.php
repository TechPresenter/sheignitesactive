<?php
/**
 * Policy pages seeded from the client's "Website Policies & Shipping Configuration" draft.
 * Tokens like {{store_email}} are replaced from Settings when the page is served,
 * so pending contact details fill in automatically once added in Admin → Settings.
 */
$effective = '<p class="muted">Effective date: 14 December 2026 · Working draft — pending legal/tax review before go-live.</p>';

$pages = [];

$pages[] = ['privacy-policy', 'Privacy Policy', $effective . <<<HTML
<p>This Privacy Policy explains how {{legal_name}}, operating the SHE IGNITES brand ("SHE IGNITES", "we", "us" or "our"), collects, uses, stores and shares personal information when you visit our website, place an order or contact us.</p>
<h3>Information we may collect</h3>
<ul>
<li>Contact and account details such as name, email address, mobile number and account login details.</li>
<li>Order and delivery details such as billing address, shipping address, items purchased, order history and delivery instructions.</li>
<li>Payment-related information. Payments are processed by third-party payment providers (Cashfree Payments, Razorpay); we do not store full card or banking credentials on our own systems.</li>
<li>Customer service communications, feedback, return/exchange requests and information you choose to provide.</li>
<li>Technical information such as IP address, device/browser information, website usage data and cookies or similar technologies, subject to applicable consent requirements.</li>
</ul>
<h3>How we use information</h3>
<ul>
<li>To process orders, accept payments, arrange shipping, provide tracking and manage returns, exchanges and refunds.</li>
<li>To respond to questions, provide customer support and communicate important order or policy updates.</li>
<li>To maintain website security, prevent fraud, troubleshoot and improve our products and services.</li>
<li>To send promotional messages only where permitted and, where required, with your consent. You may opt out of marketing communications at any time.</li>
</ul>
<h3>When we share information</h3>
<p>We share the minimum information needed with service providers that help us operate the store, including website hosting providers, payment gateways, Shiprocket and its courier partners, customer-support providers, analytics providers, professional advisers and government/regulatory authorities where legally required. These providers may use information only for the services for which it is shared and must apply appropriate safeguards.</p>
<h3>Cookies and similar technologies</h3>
<p>Our website uses essential cookies for checkout, security and website functionality, and may use optional analytics or advertising cookies where enabled. You can control cookies through your browser settings.</p>
<h3>Location lookup at checkout</h3>
<p>If you choose “Detect my location”, your browser asks for permission and then shares your approximate coordinates with us once, so we can fill in your city, state and PIN code. The coordinates are sent to a mapping service (OpenStreetMap) to find the address and are not stored with your account. You can always type your address instead.</p>
<h3>Security, retention and your choices</h3>
<p>We use reasonable safeguards designed to protect personal information. No online system can be guaranteed completely secure. We retain information only for as long as reasonably necessary for order fulfilment, customer support, legal, tax, accounting and dispute-resolution purposes.</p>
<p>You may contact us to request access, correction or deletion of personal information, withdraw consent where processing is based on consent, or raise a privacy concern, subject to applicable law and records we are legally required to retain.</p>
<h3>Children</h3>
<p>Our website is intended for adults purchasing products for themselves or others. If you believe a child has provided personal information without appropriate authorisation, contact us.</p>
<h3>Contact and grievance details</h3>
<p>Privacy contact / Grievance Officer: {{grievance_officer}}<br>Email: {{store_email}}<br>Business address: {{store_address}}<br>Phone: {{store_phone}}</p>
HTML];

$pages[] = ['return-exchange-refund-policy', 'Return, Exchange & Refund Policy', $effective . <<<HTML
<p>At SHE IGNITES, we want you to feel confident in your purchase. This policy applies to purchases made directly through {{site_url}}. Marketplace purchases may be subject to the relevant marketplace process and policy.</p>
<h3>{{return_window_days}}-day request window</h3>
<p>You may submit a return or exchange request within {{return_window_days}} calendar days from the date the order is marked delivered. Contact {{store_email}} or WhatsApp {{store_whatsapp}} with your order number, the item(s) concerned and the reason for the request.</p>
<h3>Condition of returned items</h3>
<p>For a change-of-mind return or size exchange, the product must be unused, unworn, unwashed and undamaged, with original tags, labels and packaging intact. Products showing stains, odour, makeup, deodorant/perfume marks, signs of wear, washing or alteration may be declined for a change-of-mind return or exchange after inspection.</p>
<p>For hygiene and product-care reasons, please try on activewear over your own undergarments and do not remove tags or protective hygiene elements, if supplied, until you have decided to keep the item.</p>
<h3>Wrong, damaged, defective or materially incorrect items</h3>
<p>If an item arrives damaged, defective, incorrect or materially different from its description, contact us as soon as possible with clear photographs/video and your order details. We will assess the issue and arrange an appropriate remedy, which may include replacement, exchange or refund as required by applicable law. Nothing in this policy limits rights that cannot legally be excluded.</p>
<h3>Exchange requests</h3>
<p>Exchanges are subject to stock availability. If the requested size or item is unavailable, we will contact you to discuss an available alternative or refund, as applicable. A new order may be required where an exchange cannot be processed directly.</p>
<h3>Return pickup and shipping costs</h3>
<p>Where reverse pickup is available, we may arrange collection through our logistics partner. If pickup is unavailable, we will provide return instructions. For a change-of-mind return, the customer may be responsible for reasonable return shipping costs, as disclosed before purchase and permitted by law. Where the item is wrong, damaged or defective, SHE IGNITES will arrange or reimburse reasonable return shipping as appropriate.</p>
<h3>Refunds</h3>
<p>Approved refunds will be initiated to the original payment method where possible, or through another lawful method agreed with the customer. We aim to initiate an approved refund within 5–7 business days after the returned item is received and inspected. The bank, card issuer or payment provider may take additional time to credit the amount.</p>
<p>Any shipping fee refund will be handled in accordance with the reason for return and applicable law. Original shipping charges for a change-of-mind return may not be refundable where this was clearly disclosed and legally permitted.</p>
<h3>Items not eligible for change-of-mind return</h3>
<p>A change-of-mind return or exchange may be declined for items that are used, washed, damaged by the customer, altered, missing original tags/packaging, or returned after the request window. These exclusions do not apply where a remedy is required by law for defective, damaged, incorrect, deficient or misdescribed goods.</p>
<h3>How to request</h3>
<p>Email {{store_email}} or WhatsApp {{store_whatsapp}} with your order number, item name, reason for request and supporting photographs where relevant. You can also raise a request from <a href="/track">Track my order</a>.</p>
<h3>Grievance contact</h3>
<p>{{grievance_officer}} · {{store_email}} · {{store_phone}} · {{store_address}}</p>
HTML];

$pages[] = ['shipping-delivery-policy', 'Shipping & Delivery Policy', $effective . <<<HTML
<p>SHE IGNITES ships orders within India through Shiprocket and its available courier partners. Shipping partner, courier and serviceability may vary by destination.</p>
<h3>Order processing</h3>
<p>Orders are normally processed within {{processing_days}} business days after successful order confirmation, excluding Sundays and public holidays. During launches, promotions or high-volume periods, processing may take longer. If there is a material delay, we will make reasonable efforts to inform you.</p>
<h3>Delivery areas and timelines</h3>
<p>We deliver to serviceable PIN codes across India. The estimated delivery time is generally {{delivery_days}} business days after dispatch for most domestic destinations. This is an estimate, not a guaranteed delivery date. Remote locations, courier capacity, weather, public holidays, operational disruptions and other circumstances may affect delivery.</p>
<h3>Shipping charges and free shipping</h3>
<p>Shipping charges, if any, are displayed at checkout before payment. Standard shipping is free on prepaid orders above ₹{{free_shipping_min}}. Any COD fee, express delivery fee or special handling fee is shown before order placement.</p>
<h3>Tracking</h3>
<p>Once the order is dispatched, we share tracking details by email, SMS or other contact method provided at checkout. Tracking updates are provided by the courier partner and may take time to refresh.</p>
<h3>Incorrect address, failed delivery and delays</h3>
<p>Please check your delivery address and phone number carefully before placing an order. If a parcel is returned due to an incorrect/incomplete address, repeated failed delivery attempts or refusal to accept delivery, we will contact you to discuss next steps. Any additional shipping charge will be disclosed before it is applied and will be subject to applicable law.</p>
<h3>International shipping</h3>
<p>International shipping is not available at launch. SHE IGNITES may introduce international delivery in the future after confirming courier availability, export documentation, customs duties/taxes, payment processing, delivery timelines and country-specific restrictions. The website will be updated before international orders are accepted.</p>
<h3>Contact</h3>
<p>{{store_email}} · {{store_phone}}</p>
HTML];

$pages[] = ['cancellation-policy', 'Cancellation Policy', $effective . <<<HTML
<p>If you wish to cancel an order, contact {{store_email}} or WhatsApp {{store_whatsapp}} as soon as possible and include your order number. Logged-in customers can also cancel from <strong>My account → Orders</strong> while an order is still being processed.</p>
<p><strong>Before dispatch:</strong> We will make reasonable efforts to cancel the order. If payment has already been collected and cancellation is accepted, the refund will be initiated to the original payment method where possible.</p>
<p><strong>After dispatch:</strong> The order may no longer be cancellable through our system. You may contact us for assistance; any return will be handled under the Return, Exchange &amp; Refund Policy and applicable law.</p>
<p>If SHE IGNITES cancels an order because an item is unavailable or we cannot fulfil it, any amount paid for the cancelled item will be refunded.</p>
<p>Refund processing time after an accepted cancellation is generally 5–7 business days from initiation, subject to the payment provider or bank.</p>
HTML];

$pages[] = ['product-quality-warranty-policy', 'Product Quality & Warranty Policy', $effective . <<<HTML
<p>SHE IGNITES does not currently offer a separate voluntary or extended product warranty unless a specific product page or written confirmation states otherwise.</p>
<p>This does not affect any rights or remedies available under applicable consumer law. If you receive a product that is defective, damaged, incorrect or materially different from its description, contact {{store_email}} or WhatsApp {{store_whatsapp}} with your order number and supporting photographs/video. We will review the issue and provide an appropriate remedy as required by law.</p>
<p>Normal wear and tear, damage caused by improper washing or care, alterations, accidental damage or misuse may not qualify as a manufacturing defect. Please follow the garment care instructions supplied with the product.</p>
HTML];

$pages[] = ['terms-conditions', 'Terms & Conditions', $effective . <<<HTML
<p>This website is operated by {{legal_name}} (GSTIN {{gstin}}), {{store_address}}. By placing an order you agree to these terms, our Privacy Policy and the policies linked in the footer.</p>
<h3>Products, pricing and GST</h3>
<p>All prices are in Indian Rupees and are inclusive of GST at the applicable rate. A GST tax invoice is issued for every order and is available from your order page. Product colours may vary slightly from screen images.</p>
<h3>Orders and payment</h3>
<p>An order is confirmed only after successful payment (or COD confirmation). We may cancel an order where a product is unavailable, a price or description error occurred, or we suspect fraud; any amount paid will be refunded.</p>
<h3>Trademark</h3>
<p>SHE IGNITES is a brand of {{legal_name}}. Trademark application in process. Content, designs and imagery on this website may not be reproduced without permission.</p>
<h3>Governing law</h3>
<p>These terms are governed by the laws of India. Courts at New Delhi have exclusive jurisdiction, subject to applicable consumer-protection law.</p>
<h3>Contact</h3>
<p>{{store_email}} · {{store_phone}} · {{store_address}}</p>
HTML];
