<?php
// Run: php tools_generate_jwt_secret.php
echo bin2hex(random_bytes(32)), PHP_EOL;
