<?php

namespace App\Tests\Pages;

use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Les pages, comme dans un navigateur : connexion, droits, limites de sécurité. */
class PagesTest extends WebTestCase
{
    private function connecter($client, string $identifiant): void
    {
        $client->loginUser(self::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => $identifiant.'@cofinacorp.com']));
    }

    public function testUnVisiteurEstRenvoyeVersLaConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/demandes');
        self::assertResponseRedirects('/connexion');
        $client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Connexion');
    }

    public function testLaConnexionEstLaSeulePorteDEntree(): void
    {
        $client = static::createClient();
        $client->request('GET', '/connexion');
        self::assertSelectorNotExists('a[href*="inscription"]');
        foreach (['/espace-responsables', '/inscription', '/inscription-responsables/ad0cb691c9c2c97a2a370642'] as $ancienneAdresse) {
            $client->request('GET', $ancienneAdresse);
            self::assertResponseRedirects('/connexion', null, $ancienneAdresse.' doit renvoyer vers la connexion.');
        }
    }

    public function testPremiereConnexionMotDePassePuisSignatureAvantLaPlateforme(): void
    {
        $client = static::createClient();
        $utilisateurs = self::getContainer()->get(UtilisateurRepository::class);
        $em = self::getContainer()->get('doctrine')->getManager();
        $hasher = self::getContainer()->get('security.user_password_hasher');

        $nouveau = (new \App\Entity\Utilisateur())
            ->setEmail('nouvelle.recrue@cofinacorp.com')->setPrenom('Nouvelle')->setNom('Recrue')
            ->setFonction('Assistante')->setRole('ROLE_DEMANDEUR')
            ->setDepartement($utilisateurs->findOneBy(['email' => 'awa.ndiaye@cofinacorp.com'])->getDepartement())
            ->setMotDePasseProvisoire(true);
        $nouveau->setMotDePasse($hasher->hashPassword($nouveau, 'Provisoire1'));
        $em->persist($nouveau);
        $em->flush();

        $client->loginUser($nouveau);
        $client->request('GET', '/demandes');
        self::assertResponseRedirects('/mon-mot-de-passe', null, 'Étape 1 : changer le mot de passe par défaut.');

        $crawler = $client->request('GET', '/mon-mot-de-passe');
        $client->submit($crawler->filter('form')->form(['actuel' => 'Provisoire1', 'nouveau' => 'MonSecret2026', 'confirmation' => 'MonSecret2026']));
        self::assertResponseRedirects('/ma-signature', null, 'Étape 2 : enregistrer sa signature.');

        $client->request('GET', '/demandes');
        self::assertResponseRedirects('/ma-signature', null, 'Sans signature, pas d\'accès à la plateforme.');
    }

    public function testUnDemandeurNEntrePasDansLAdministration(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'awa.ndiaye');
        $client->request('GET', '/journal');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/fournisseurs');
        self::assertResponseStatusCodeSame(403);
    }

    public function testFacilitiesAccedeAuRepertoireDesFournisseurs(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'koffi.nguessan');
        $client->request('GET', '/fournisseurs');
        self::assertResponseIsSuccessful();
    }

    public function testLHistoriqueEtLExportFonctionnent(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'regis.kouame');
        $client->request('GET', '/historique?mois=');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Historique mensuel');
        $client->request('GET', '/historique?mois=&statut=&type=&departement=&q=');
        self::assertResponseIsSuccessful('Le formulaire de filtres envoie des champs vides : ils doivent être acceptés.');
        $client->request('GET', '/historique/export?mois=&statut=&type=&departement=&q=');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    public function testLesListesSontPaginees(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'regis.kouame');
        $client->request('GET', '/demandes?q=FED-2026-0001');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#tableDemandes tbody a.ref');
    }

    public function testCinqEchecsDeConnexionBloquentLeCompte(): void
    {
        $client = static::createClient();
        self::getContainer()->get('cache.rate_limiter')->clear();
        for ($i = 0; $i < 6; ++$i) {
            $crawler = $client->request('GET', '/connexion');
            $client->submit($crawler->selectButton('Se connecter')->form(['email' => 'paul.yao@cofinacorp.com', 'motDePasse' => 'mauvais'.$i]));
            $client->followRedirect();
        }
        self::assertSelectorTextContains('.alert-error', 'Trop de tentatives');
    }

    public function testLaSessionExpireApresInactivite(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'awa.ndiaye');
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $session = $client->getRequest()->getSession();
        $session->set('derniere_activite', time() - 3600);
        $session->save();
        $client->request('GET', '/demandes');
        self::assertResponseRedirects('/connexion?expiree=1');
    }

    public function testLesInjectionsSqlSontNeutralisees(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'awa.ndiaye');
        $attaques = ["' OR '1'='1", "%' OR 1=1 -- ", "'; DROP TABLE demande; --", '" OR ""="', "' UNION SELECT email, mot_de_passe FROM utilisateur -- "];

        foreach ($attaques as $attaque) {
            $client->request('GET', '/demandes', ['q' => $attaque]);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(0, '#tableDemandes tbody a.ref', 'La recherche « '.$attaque.' » ne doit rien renvoyer.');

            $client->request('GET', '/historique', ['q' => $attaque, 'statut' => $attaque, 'type' => $attaque, 'departement' => $attaque, 'mois' => $attaque]);
            self::assertResponseIsSuccessful();
        }

        $client->request('GET', '/demandes', ['q' => '%']);
        self::assertSelectorCount(0, '#tableDemandes tbody a.ref', 'Le caractère % est cherché tel quel, ce n\'est pas un joker.');
        $client->request('GET', '/historique', ['mois' => '2026-13']);
        self::assertResponseIsSuccessful('Un mois impossible est ignoré au lieu de provoquer une erreur.');

        self::assertGreaterThan(0, self::getContainer()->get('doctrine')->getConnection()->fetchOne('SELECT COUNT(*) FROM demande'), 'La table demande existe toujours.');
    }

    public function testUneInjectionSqlALaConnexionEchoue(): void
    {
        $client = static::createClient();
        self::getContainer()->get('cache.rate_limiter')->clear();
        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form(['email' => "admin@cofinacorp.com' OR '1'='1' -- ", 'motDePasse' => "' OR '1'='1"]));
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'E-mail ou mot de passe incorrect.');
    }

    public function testLesEntetesDeSecuriteSontEnvoyes(): void
    {
        $client = static::createClient();
        $client->request('GET', '/connexion');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }

    public function testLAdminCreeUnCompteAvecCompteMenuesDepensesEtLeNumeroEstCommunique(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'mireille.gbagbo');
        $crawler = $client->request('GET', '/utilisateurs/nouveau');
        self::assertSelectorNotExists('select[name="n1"]', 'Plus de « N+1 du chef de département ».');
        self::assertSelectorNotExists('input[name="responsable"]');
        self::assertSelectorTextNotContains('#departement', 'responsable');

        $formulaire = $crawler->selectButton('Créer le compte')->form([
            'prenom' => 'Jean', 'nom' => 'Test', 'email' => 'jean.test@cofinacorp.com', 'fonction' => 'Chargé de clientèle',
            'role' => 'ROLE_DEMANDEUR', 'departement' => (string) $crawler->filter('#departement option')->eq(1)->attr('value'),
            'motDePasse' => 'Bienvenue2026',
        ]);
        $formulaire['compteMenuesDepenses']->tick();
        $client->submit($formulaire);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.kv', 'N° de compte menues dépenses');

        $jean = self::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => 'jean.test@cofinacorp.com']);
        self::assertNotNull($jean->getNumeroCompteMd());
        $notification = self::getContainer()->get(\App\Repository\NotificationRepository::class)->findOneBy(['destinataire' => $jean]);
        self::assertStringContainsString($jean->getNumeroCompteMd(), $notification->message);
    }
}
