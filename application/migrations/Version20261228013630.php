<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228013630 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suppression du « N+1 du chef de département » : tout utilisateur peut valider une FED';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B331B7BDD7');
        $this->addSql('DROP INDEX IDX_1D1C63B331B7BDD7 ON utilisateur');
        $this->addSql('ALTER TABLE utilisateur DROP n1_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD n1_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD CONSTRAINT FK_1D1C63B331B7BDD7 FOREIGN KEY (n1_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_1D1C63B331B7BDD7 ON utilisateur (n1_id)');
    }
}
