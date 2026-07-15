<?php
/**
 * PHPMailer SPL autoloader.
 */
spl_autoload_register(function ($class) {
    // project-specific namespace prefix
    $prefix = 'PHPMailer\\PHPMailer\\';
    $base_dir = __DIR__ . '/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relative_class = substr($class, $len);
    $file = $base_dir . $relative_class . '.php';
    if (file_exists($file)) {
        require $file;
    }
});
