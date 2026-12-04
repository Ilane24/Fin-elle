<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204171701 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inscription des responsables par lien : compte en attente de validation, demande de chef de département';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD en_attente_validation TINYINT DEFAULT 0 NOT NULL, ADD chef_demande TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP en_attente_validation, DROP chef_demande');
    }
}
