<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201211948 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Circuit des demandes : tables demande, visa, historique, notification, journal_audit et case Facilities';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE demande (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(20) NOT NULL, type VARCHAR(10) NOT NULL, statut VARCHAR(20) NOT NULL, version SMALLINT NOT NULL, cree_le DATETIME NOT NULL, objet VARCHAR(255) NOT NULL, precisions LONGTEXT DEFAULT NULL, proforma_jointe TINYINT NOT NULL, fichier_proforma VARCHAR(255) DEFAULT NULL, montant_estime INT NOT NULL, tranche SMALLINT NOT NULL, proformas JSON NOT NULL, numero_compte_md VARCHAR(20) DEFAULT NULL, reserve_raf LONGTEXT DEFAULT NULL, date_raf DATETIME DEFAULT NULL, proforma_retenue SMALLINT DEFAULT NULL, montant_valide INT DEFAULT NULL, montant_lettres VARCHAR(255) DEFAULT NULL, reserve_cfo LONGTEXT DEFAULT NULL, date_cfo DATETIME DEFAULT NULL, compta_numero VARCHAR(10) DEFAULT NULL, budget_previsionnel INT DEFAULT NULL, realisation_mensuelle INT DEFAULT NULL, imputation VARCHAR(255) DEFAULT NULL, designation VARCHAR(255) DEFAULT NULL, pieces_justificatives JSON NOT NULL, bc_numero VARCHAR(20) DEFAULT NULL, bc_fournisseur VARCHAR(150) DEFAULT NULL, bc_adresse VARCHAR(255) DEFAULT NULL, bc_reference VARCHAR(100) DEFAULT NULL, bc_telephone VARCHAR(30) DEFAULT NULL, bc_email VARCHAR(180) DEFAULT NULL, bc_lignes JSON NOT NULL, bc_total INT DEFAULT NULL, bc_conditions VARCHAR(100) DEFAULT NULL, debut_achat DATETIME DEFAULT NULL, achat_fournisseur VARCHAR(150) DEFAULT NULL, achat_montant INT DEFAULT NULL, achat_facture VARCHAR(255) DEFAULT NULL, achat_commentaire LONGTEXT DEFAULT NULL, date_achat DATETIME DEFAULT NULL, motif_rejet LONGTEXT DEFAULT NULL, demandeur_id INT NOT NULL, n1_id INT NOT NULL, rejete_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_2694D7A5AEA34913 (reference), INDEX IDX_2694D7A595A6EE59 (demandeur_id), INDEX IDX_2694D7A531B7BDD7 (n1_id), INDEX IDX_2694D7A5F707178C (rejete_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE historique (id INT AUTO_INCREMENT NOT NULL, action VARCHAR(255) NOT NULL, commentaire LONGTEXT DEFAULT NULL, le DATETIME NOT NULL, demande_id INT NOT NULL, auteur_id INT NOT NULL, INDEX IDX_EDBFD5EC80E95E18 (demande_id), INDEX IDX_EDBFD5EC60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE journal_audit (id INT AUTO_INCREMENT NOT NULL, utilisateur VARCHAR(180) NOT NULL, action VARCHAR(255) NOT NULL, cible VARCHAR(50) NOT NULL, ip VARCHAR(45) NOT NULL, le DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, message VARCHAR(255) NOT NULL, lue TINYINT NOT NULL, le DATETIME NOT NULL, destinataire_id INT NOT NULL, demande_id INT DEFAULT NULL, INDEX IDX_BF5476CAA4F84F6E (destinataire_id), INDEX IDX_BF5476CA80E95E18 (demande_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE visa (id INT AUTO_INCREMENT NOT NULL, niveau VARCHAR(20) NOT NULL, signe_le DATETIME NOT NULL, reprise TINYINT NOT NULL, empreinte VARCHAR(64) NOT NULL, demande_id INT NOT NULL, signataire_id INT NOT NULL, UNIQUE INDEX UNIQ_16B1AB0880E95E184BDFF36B (demande_id, niveau), INDEX IDX_16B1AB0880E95E18 (demande_id), INDEX IDX_16B1AB087CA20CDB (signataire_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A595A6EE59 FOREIGN KEY (demandeur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A531B7BDD7 FOREIGN KEY (n1_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A5F707178C FOREIGN KEY (rejete_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE historique ADD CONSTRAINT FK_EDBFD5EC80E95E18 FOREIGN KEY (demande_id) REFERENCES demande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique ADD CONSTRAINT FK_EDBFD5EC60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAA4F84F6E FOREIGN KEY (destinataire_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA80E95E18 FOREIGN KEY (demande_id) REFERENCES demande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE visa ADD CONSTRAINT FK_16B1AB0880E95E18 FOREIGN KEY (demande_id) REFERENCES demande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE visa ADD CONSTRAINT FK_16B1AB087CA20CDB FOREIGN KEY (signataire_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE utilisateur ADD facilities TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A595A6EE59');
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A531B7BDD7');
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A5F707178C');
        $this->addSql('ALTER TABLE historique DROP FOREIGN KEY FK_EDBFD5EC80E95E18');
        $this->addSql('ALTER TABLE historique DROP FOREIGN KEY FK_EDBFD5EC60BB6FE6');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA4F84F6E');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA80E95E18');
        $this->addSql('ALTER TABLE visa DROP FOREIGN KEY FK_16B1AB0880E95E18');
        $this->addSql('ALTER TABLE visa DROP FOREIGN KEY FK_16B1AB087CA20CDB');
        $this->addSql('DROP TABLE demande');
        $this->addSql('DROP TABLE historique');
        $this->addSql('DROP TABLE journal_audit');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE visa');
        $this->addSql('ALTER TABLE utilisateur DROP facilities');
    }
}
