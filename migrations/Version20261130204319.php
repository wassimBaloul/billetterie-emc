<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130204319 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, full_name VARCHAR(150) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE event (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(200) NOT NULL, type VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE orders (id INT AUTO_INCREMENT NOT NULL, channel VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, total_cents INT NOT NULL, note VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, paid_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, customer_id INT DEFAULT NULL, sold_by_id INT DEFAULT NULL, INDEX idx_order_status (status), INDEX IDX_E52FFDEE9395C3F3 (customer_id), INDEX IDX_E52FFDEE148EA8A1 (sold_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE payment (id INT AUTO_INCREMENT NOT NULL, amount_cents INT NOT NULL, status VARCHAR(20) NOT NULL, idempotency_key VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, order_id INT NOT NULL, UNIQUE INDEX uniq_payment_idem (idempotency_key), INDEX IDX_6D28840D8D9F6D38 (order_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE performance (id INT AUTO_INCREMENT NOT NULL, starts_at DATETIME NOT NULL, status VARCHAR(20) NOT NULL, event_id INT NOT NULL, seating_plan_id INT NOT NULL, INDEX IDX_82D7968171F7E88B (event_id), INDEX IDX_82D7968119E3A7BA (seating_plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE performance_seat (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(10) NOT NULL, hold_expires_at DATETIME DEFAULT NULL, hold_token VARCHAR(64) DEFAULT NULL, performance_id INT NOT NULL, seat_id INT NOT NULL, order_id INT DEFAULT NULL, INDEX idx_ps_status (performance_id, status), INDEX idx_ps_hold (status, hold_expires_at), UNIQUE INDEX uniq_performance_seat (performance_id, seat_id), INDEX IDX_F5A7B85BB91ADEEE (performance_id), INDEX IDX_F5A7B85BC1DAFE35 (seat_id), INDEX IDX_F5A7B85B8D9F6D38 (order_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE price_rule (id INT AUTO_INCREMENT NOT NULL, amount_cents INT NOT NULL, performance_id INT NOT NULL, zone_id INT NOT NULL, tariff_id INT NOT NULL, UNIQUE INDEX uniq_price_rule (performance_id, zone_id, tariff_id), INDEX IDX_3B8A5E76B91ADEEE (performance_id), INDEX IDX_3B8A5E769F2C3FAB (zone_id), INDEX IDX_3B8A5E7692348FD2 (tariff_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE refund (id INT AUTO_INCREMENT NOT NULL, amount_cents INT NOT NULL, status VARCHAR(20) NOT NULL, reason VARCHAR(255) DEFAULT NULL, idempotency_key VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, payment_id INT NOT NULL, UNIQUE INDEX uniq_refund_idem (idempotency_key), INDEX IDX_5B2C14584C3A3BB (payment_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE seat (id INT AUTO_INCREMENT NOT NULL, row_label VARCHAR(10) NOT NULL, number INT NOT NULL, x INT DEFAULT NULL, y INT DEFAULT NULL, zone_id INT NOT NULL, UNIQUE INDEX uniq_seat_position (zone_id, row_label, number), INDEX IDX_3D5C36669F2C3FAB (zone_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE seating_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, venue_id INT NOT NULL, INDEX IDX_DD693D3740A73EBA (venue_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE tariff (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(30) NOT NULL, label VARCHAR(100) NOT NULL, group_threshold INT DEFAULT NULL, requires_proof TINYINT DEFAULT 0 NOT NULL, staff_only TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX uniq_tariff_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ticket (id INT AUTO_INCREMENT NOT NULL, price_cents INT NOT NULL, qr_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, order_id INT NOT NULL, performance_seat_id INT NOT NULL, tariff_id INT NOT NULL, UNIQUE INDEX uniq_ticket_qr (qr_token), INDEX IDX_97A0ADA38D9F6D38 (order_id), INDEX IDX_97A0ADA36206166F (performance_seat_id), INDEX IDX_97A0ADA392348FD2 (tariff_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE venue (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(150) NOT NULL, address VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE zone (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, position INT DEFAULT 0 NOT NULL, standing TINYINT DEFAULT 0 NOT NULL, seating_plan_id INT NOT NULL, INDEX IDX_A0EBC00719E3A7BA (seating_plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT FK_E52FFDEE9395C3F3 FOREIGN KEY (customer_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT FK_E52FFDEE148EA8A1 FOREIGN KEY (sold_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id)');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D7968171F7E88B FOREIGN KEY (event_id) REFERENCES event (id)');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D7968119E3A7BA FOREIGN KEY (seating_plan_id) REFERENCES seating_plan (id)');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85BB91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85BC1DAFE35 FOREIGN KEY (seat_id) REFERENCES seat (id)');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85B8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE price_rule ADD CONSTRAINT FK_3B8A5E76B91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE price_rule ADD CONSTRAINT FK_3B8A5E769F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE price_rule ADD CONSTRAINT FK_3B8A5E7692348FD2 FOREIGN KEY (tariff_id) REFERENCES tariff (id)');
        $this->addSql('ALTER TABLE refund ADD CONSTRAINT FK_5B2C14584C3A3BB FOREIGN KEY (payment_id) REFERENCES payment (id)');
        $this->addSql('ALTER TABLE seat ADD CONSTRAINT FK_3D5C36669F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE seating_plan ADD CONSTRAINT FK_DD693D3740A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA38D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA36206166F FOREIGN KEY (performance_seat_id) REFERENCES performance_seat (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA392348FD2 FOREIGN KEY (tariff_id) REFERENCES tariff (id)');
        $this->addSql('ALTER TABLE zone ADD CONSTRAINT FK_A0EBC00719E3A7BA FOREIGN KEY (seating_plan_id) REFERENCES seating_plan (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE orders DROP FOREIGN KEY FK_E52FFDEE9395C3F3');
        $this->addSql('ALTER TABLE orders DROP FOREIGN KEY FK_E52FFDEE148EA8A1');
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D8D9F6D38');
        $this->addSql('ALTER TABLE performance DROP FOREIGN KEY FK_82D7968171F7E88B');
        $this->addSql('ALTER TABLE performance DROP FOREIGN KEY FK_82D7968119E3A7BA');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85BB91ADEEE');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85BC1DAFE35');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85B8D9F6D38');
        $this->addSql('ALTER TABLE price_rule DROP FOREIGN KEY FK_3B8A5E76B91ADEEE');
        $this->addSql('ALTER TABLE price_rule DROP FOREIGN KEY FK_3B8A5E769F2C3FAB');
        $this->addSql('ALTER TABLE price_rule DROP FOREIGN KEY FK_3B8A5E7692348FD2');
        $this->addSql('ALTER TABLE refund DROP FOREIGN KEY FK_5B2C14584C3A3BB');
        $this->addSql('ALTER TABLE seat DROP FOREIGN KEY FK_3D5C36669F2C3FAB');
        $this->addSql('ALTER TABLE seating_plan DROP FOREIGN KEY FK_DD693D3740A73EBA');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA38D9F6D38');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA36206166F');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA392348FD2');
        $this->addSql('ALTER TABLE zone DROP FOREIGN KEY FK_A0EBC00719E3A7BA');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE event');
        $this->addSql('DROP TABLE orders');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE performance');
        $this->addSql('DROP TABLE performance_seat');
        $this->addSql('DROP TABLE price_rule');
        $this->addSql('DROP TABLE refund');
        $this->addSql('DROP TABLE seat');
        $this->addSql('DROP TABLE seating_plan');
        $this->addSql('DROP TABLE tariff');
        $this->addSql('DROP TABLE ticket');
        $this->addSql('DROP TABLE venue');
        $this->addSql('DROP TABLE zone');
    }
}
