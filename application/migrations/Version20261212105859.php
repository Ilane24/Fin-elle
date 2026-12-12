<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212105859 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bon de commande délivré sans signature de la Comptabilité : date et auteur de la délivrance';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande ADD bc_delivre_le DATETIME DEFAULT NULL, ADD bc_delivre_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A5BB10C6E1 FOREIGN KEY (bc_delivre_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2694D7A5BB10C6E1 ON demande (bc_delivre_par_id)');

        $this->addSql("UPDATE demande d INNER JOIN visa v ON v.demande_id = d.id AND v.niveau = 'bc'
            SET d.bc_delivre_le = v.signe_le, d.bc_delivre_par_id = v.signataire_id");
        $this->addSql("DELETE FROM visa WHERE niveau = 'bc'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A5BB10C6E1');
        $this->addSql('DROP INDEX IDX_2694D7A5BB10C6E1 ON demande');
        $this->addSql('ALTER TABLE demande DROP bc_delivre_le, DROP bc_delivre_par_id');
    }
}
