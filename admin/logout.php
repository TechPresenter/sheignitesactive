<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
if (admin_user()) {
    audit('logout', 'admin', admin_user()['id'], get('why') === 'idle' ? ['reason' => 'idle'] : []);
}
Security::adminSignOut();
session_regenerate_id(true);
redirect('login.php' . (get('why') === 'idle' ? '?out=idle' : ''));
