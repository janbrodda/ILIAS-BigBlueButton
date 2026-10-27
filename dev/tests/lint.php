<?php
declare(strict_types=1);
if (getenv('ILIAS_CLIENT_NAME') !== 'bbbdev') { throw new RuntimeException('Isolated lab only'); }
$root = '/var/www/html/public/Customizing/global/plugins/Services/Repository/RepositoryObject/BigBlueButton';
$count = 0;
$failed = false;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') { continue; }
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $status);
    $text = implode("\n", $output);
    if ($status !== 0 || str_contains($text, 'Deprecated:') || str_contains($text, 'Warning:')) {
        echo $text . "\n";
        $failed = true;
    }
    ++$count;
}
echo ($failed ? 'FAIL' : 'PASS') . ': strict syntax/deprecation scan of ' . $count . ' PHP files; PHP=' . PHP_VERSION . "\n";
exit($failed ? 1 : 0);
