<?php
require_once __DIR__ . '/config/bootstrap.php';
db()->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS reset_token VARCHAR(100) NULL, ADD COLUMN IF NOT EXISTS reset_expires TIMESTAMP NULL');
echo "Migrated";
