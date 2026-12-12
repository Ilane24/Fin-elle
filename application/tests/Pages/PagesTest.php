<?php

namespace App\Tests\Pages;

use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Les pages, comme dans un navigateur : connexion, droits, limites de sécurité. */
class PagesTest extends WebTestCase
{
    private function connecter($client, string $identifiant): void
    {
        $client->loginUser(self::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => $identifiant.'@cofina-demo.com']));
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

    public function testLaPageDeConnexionDesCollaborateursNeMontrePasLEspaceResponsables(): void
    {
        $client = static::createClient();
        $client->request('GET', '/connexion');
        self::assertSelectorNotExists('a[href*="espace-responsables"]');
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
        for ($i = 0; $i < 6; ++$i) {
            $crawler = $client->request('GET', '/connexion');
            $client->submit($crawler->selectButton('Se connecter')->form(['email' => 'paul.yao@cofina-demo.com', 'motDePasse' => 'mauvais'.$i]));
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
}
