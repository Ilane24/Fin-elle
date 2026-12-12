<?php

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class InactiviteSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urls,
        #[Autowire('%env(int:APP_INACTIVITE_MINUTES)%')] private int $minutes,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['verifier', 5]];
    }

    public function verifier(RequestEvent $event): void
    {
        $requete = $event->getRequest();
        if (!$event->isMainRequest() || !$requete->hasSession() || !$this->security->getUser() instanceof Utilisateur) {
            return;
        }

        $session = $requete->getSession();
        $maintenant = time();
        $derniere = (int) $session->get('derniere_activite', $maintenant);

        if ($maintenant - $derniere > $this->minutes * 60) {
            $this->security->logout(false);
            $event->setResponse(new RedirectResponse($this->urls->generate('connexion', ['expiree' => 1])));

            return;
        }
        $session->set('derniere_activite', $maintenant);
    }
}
