-- Bases de dados isoladas para a suite de testes (inclui as criadas por `artisan test --parallel`).
CREATE DATABASE IF NOT EXISTS rentacar_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `rentacar\_testing%`.* TO 'rentacar'@'%';
