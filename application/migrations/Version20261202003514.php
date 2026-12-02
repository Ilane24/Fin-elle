<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202003514 extends AbstractMigration
{
    public const DEPARTEMENTS = [
        'IT (Informatique Technology)',
        'OPERATION (OPS)',
        'FINANCES ET COMPTABILITES',
        'FACILITIES',
        'CALL CENTER',
        'CREDIT',
        'CONTROLE INTERNE',
        'REMEDIATION',
        'REMEDIAL',
        'RECOUVREMENT AMIABLE',
    ];

    public function getDescription(): string
    {
        return 'Chaque département a un responsable (N+1 de ses membres) ; liste des départements de Fin\'Elle';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE departement ADD responsable_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE departement ADD CONSTRAINT FK_C1765B6353C59D72 FOREIGN KEY (responsable_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_C1765B6353C59D72 ON departement (responsable_id)');

        $this->addSql('UPDATE departement d SET d.responsable_id = (
            SELECT u.n1_id FROM utilisateur u INNER JOIN utilisateur chef ON chef.id = u.n1_id
            WHERE u.departement_id = d.id AND chef.departement_id = d.id
            GROUP BY u.n1_id ORDER BY COUNT(*) DESC LIMIT 1
        )');
        $this->addSql('UPDATE utilisateur u INNER JOIN departement d ON d.id = u.departement_id
            SET u.n1_id = NULL WHERE d.responsable_id IS NOT NULL AND d.responsable_id <> u.id');

        foreach (self::DEPARTEMENTS as $nom) {
            $this->addSql('INSERT IGNORE INTO departement (nom) VALUES (?)', [$nom]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE utilisateur u INNER JOIN departement d ON d.id = u.departement_id
            SET u.n1_id = d.responsable_id WHERE d.responsable_id <> u.id');
        $this->addSql('ALTER TABLE departement DROP FOREIGN KEY FK_C1765B6353C59D72');
        $this->addSql('DROP INDEX IDX_C1765B6353C59D72 ON departement');
        $this->addSql('ALTER TABLE departement DROP responsable_id');
    }
}
