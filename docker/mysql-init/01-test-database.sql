-- The test database, so `php artisan test` works inside the container too.
-- Runs once, on the first start of an empty data volume.
CREATE DATABASE IF NOT EXISTS clinicflow_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;

GRANT ALL PRIVILEGES ON clinicflow_test.* TO 'clinicflow'@'%';
FLUSH PRIVILEGES;
