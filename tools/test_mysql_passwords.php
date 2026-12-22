<?php
$passwords = [
    '', 'root', 'admin', 'password', '123456', '12345678', '123456789',
    'lenovo', 'Lenovo', 'Lenovo@123', 'lenovo123',
    'Root@123', 'Root1234', 'Admin@123', 'admin123', 'Admin1234',
    'mysql', 'mysql123', 'Mysql@123',
    'bagde', 'Bagde', 'Bagde@123', 'BagdeERP', 'BagdeERP@123', 'ranjeet', 'Ranjeet@123',
    'system', 'manager', 'toor'
];

$users = ['root', 'bagde', 'admin', 'bagde_erp', 'bagdeerp'];

foreach ($users as $u) {
    foreach ($passwords as $p) {
        try {
            $pdo = new PDO("mysql:host=127.0.0.1;port=3306", $u, $p, [PDO::ATTR_TIMEOUT => 1]);
            echo "SUCCESS! User: {$u}, Password: {$p}\n";
            foreach ($pdo->query("SHOW DATABASES") as $row) {
                echo " - {$row[0]}\n";
            }
            exit(0);
        } catch (PDOException $e) {
            // continue
        }
    }
}
echo "No match found.\n";
