<?php

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class PremiereConnexionSubscriber implements EventSubscriberInterface
{
    private const ROUTES_TOUJOURS_AUTORISEES = ['connexion', 'connexion_responsables', 'deconnexion', 'inscription', 'inscription_responsables'];

    public function __construct(private Security $security, private UrlGeneratorInterface $urls)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => 'verifier'];
    }

    public function verifier(RequestEvent $event): void
    {
        $utilisateur = $this->security->getUser();
        if (!$event->isMainRequest() || !$utilisateur instanceof Utilisateur) {
            return;
        }

        $route = (string) $event->getRequest()->attributes->get('_route');
        if ($route === '' || str_starts_with($route, '_') || in_array($route, self::ROUTES_TOUJOURS_AUTORISEES, true)) {
            return;
        }

        if ($utilisateur->isMotDePasseProvisoire()) {
            if ($route !== 'mot_de_passe') {
                $event->setResponse(new RedirectResponse($this->urls->generate('mot_de_passe')));
            }

            return;
        }

        if ($utilisateur->getSignature() === null && !in_array($route, ['signature', 'signature_enregistrer'], true)) {
            $event->setResponse(new RedirectResponse($this->urls->generate('signature')));
        }
    }
}
