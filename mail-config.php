<?php
/* Solid Ground Electric: settings for send.php.
   Fill these in on the server (Bluehost > File Manager), not in a public repo. */
if (!defined('SGE_MAILER')) { http_response_code(403); exit; }

return [
  /* Where job requests arrive. In cPanel > Forwarders, jobs@ is forwarded to the owner's Gmail. */
  'to'        => 'jobs@solidgroundelectricllc.com',
  /* Extra copy. Leave '' while the forwarder is on, or every request arrives twice.
     Only fill it (e.g. 'solidgroundelectric26@gmail.com') if you do NOT create the forwarder. */
  'bcc'       => '',

  /* Mailbox that SENDS the emails. Create it in Bluehost > Email Accounts. */
  'from'      => 'jobs@solidgroundelectricllc.com',
  'from_name' => 'Solid Ground Electric',

  /* SMTP login for that mailbox (recommended: emails land in inbox, not spam).
     Bluehost: host mail.<domain> port 465 (SSL). If 'smtp_pass' is empty, PHP mail() is used instead. */
  'smtp_host' => 'mail.solidgroundelectricllc.com',
  'smtp_port' => 465,
  'smtp_user' => 'jobs@solidgroundelectricllc.com',
  'smtp_pass' => '',

  /* Send the customer a "we got it" email when they leave an address. */
  'autoreply' => true,
  'phone'     => '(207) 713-1857',
];
