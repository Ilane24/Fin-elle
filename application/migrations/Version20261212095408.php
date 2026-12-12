<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212095408 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Répertoire des fournisseurs, accès au répertoire, rappels du délai d\'achat de 72 h';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fournisseur (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, type VARCHAR(20) NOT NULL, domaine VARCHAR(150) DEFAULT NULL, contact VARCHAR(150) DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, adresse VARCHAR(255) DEFAULT NULL, actif TINYINT NOT NULL, cree_le DATETIME NOT NULL, ajoute_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_369ECA326C6E55B5 (nom), INDEX IDX_369ECA32DAA76F43 (ajoute_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE fournisseur ADD CONSTRAINT FK_369ECA32DAA76F43 FOREIGN KEY (ajoute_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE demande ADD rappel_achat_envoye TINYINT DEFAULT 0 NOT NULL, ADD retard_achat_signale TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD acces_repertoire TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE fournisseur DROP FOREIGN KEY FK_369ECA32DAA76F43');
        $this->addSql('DROP TABLE fournisseur');
        $this->addSql('ALTER TABLE demande DROP rappel_achat_envoye, DROP retard_achat_signale');
        $this->addSql('ALTER TABLE utilisateur DROP acces_repertoire');
    }
}
