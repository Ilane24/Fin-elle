<?php

namespace App\EventSubscriber;

use App\Service\Journal;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class AuditConnexionSubscriber implements EventSubscriberInterface
{
    public function __construct(private Journal $journal)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'connexionReussie',
            LoginFailureEvent::class => 'connexionEchouee',
            LogoutEvent::class => 'deconnexion',
        ];
    }

    public function connexionReussie(LoginSuccessEvent $evenement): void
    {
        $this->journal->noter('Connexion réussie', '—', $evenement->getUser()->getUserIdentifier());
    }

    public function connexionEchouee(LoginFailureEvent $evenement): void
    {
        $badge = $evenement->getPassport()?->getBadge(UserBadge::class);
        $email = $badge instanceof UserBadge ? $badge->getUserIdentifier() : 'inconnu';
        $this->journal->noter('Échec de connexion', '—', mb_substr($email, 0, 180));
    }

    public function deconnexion(LogoutEvent $evenement): void
    {
        $utilisateur = $evenement->getToken()?->getUser();
        if ($utilisateur) {
            $this->journal->noter('Déconnexion', '—', $utilisateur->getUserIdentifier());
        }
    }
}
