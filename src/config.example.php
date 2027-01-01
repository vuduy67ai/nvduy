<?php
// Sao chép thành config.php rồi điền giá trị thật. Không đưa config.php lên Git.
return [
    'APP_DEBUG'        => 'false',
    'APP_BASE_URL'     => '/nvduy',
    'APP_URL'          => 'http://localhost/nvduy',

    'DB_HOST'          => '127.0.0.1',
    'DB_PORT'          => '3306',
    'DB_NAME'          => 'nvduy',
    'DB_USER'          => 'root',
    'DB_PASS'          => '',

    // Chỉ cần khi tạo tài khoản quản trị đầu tiên.
    'ADMIN_SETUP_HASH' => '',
];
