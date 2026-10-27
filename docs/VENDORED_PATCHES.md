# Minimal PHP 8.4 vendor compatibility patches

No package versions, lock references, licenses or copyright notices were changed.
The upstream plugin already tracks `vendor/`; deploy the checked-in vendor tree.

| Package (locked source) | File | Change |
| --- | --- | --- |
| bigbluebutton/bigbluebutton-api-php `aaa77710d5e352fce2c96e59293e3bdeae8b6f77` | `src/Parameters/PutRecordingTextTrackParameters.php` | Four default-null strings explicitly `?string` |
| marc-mabe/php-enum v4.7.0 `3da42cc1daceaf98c858e56f59d1ccd52b011fdc` | `src/EnumMap.php` | Default-null map explicitly `?iterable` |
| same | `src/EnumSet.php` | Default-null enumerators explicitly `?iterable` |

All three constructors already accepted null. These changes retain that behavior
without PHP 8.4's implicit-nullable deprecations. Full-tree PHP 8.3/8.4 lint with
`error_reporting=-1` is implemented in `dev/tests/lint.php`.

Running Composer install/update **inside the plugin** may overwrite these local
vendor patches. Restore the three tracked files from the checked release commit
and rerun the strict scan if dependencies are regenerated. The documented core
`composer dump-autoload` does not reinstall the plugin's dependencies.
