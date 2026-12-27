<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227233630 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plus de notion de « remplaçant » : le validateur est simplement la personne choisie par le demandeur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A51C7DB4DB');
        $this->addSql('DROP INDEX IDX_2694D7A51C7DB4DB ON demande');
        $this->addSql('ALTER TABLE demande DROP n1_absent_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande ADD n1_absent_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A51C7DB4DB FOREIGN KEY (n1_absent_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2694D7A51C7DB4DB ON demande (n1_absent_id)');
    }
}
