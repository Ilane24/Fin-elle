<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202011552 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mot de passe provisoire à changer à la première connexion';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD mot_de_passe_provisoire TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP mot_de_passe_provisoire');
    }
}
