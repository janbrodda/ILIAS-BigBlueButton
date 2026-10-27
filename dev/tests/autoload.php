<?php
declare(strict_types=1);
if (getenv('ILIAS_CLIENT_NAME') !== 'bbbdev') { throw new RuntimeException('Isolated lab only'); }
chdir('/var/www/html');
require 'vendor/composer/vendor/autoload.php';
$before = getcwd();
$had_dic = isset($GLOBALS['DIC']);
ob_start();
$loaded = class_exists('GuestLink');
$output = ob_get_clean();
if (!$loaded || $output !== '' || getcwd() !== $before || isset($GLOBALS['DIC']) !== $had_dic) {
    fwrite(STDERR, "FAIL: GuestLink autoload must not initialize ILIAS or emit a response\n");
    exit(1);
}
echo "PASS: GuestLink classmap discovery has no request/bootstrap side effects\n";
