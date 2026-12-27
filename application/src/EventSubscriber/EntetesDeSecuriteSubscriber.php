<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class EntetesDeSecuriteSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'ajouter'];
    }

    public function ajouter(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $entetes = $event->getResponse()->headers;
        $entetes->set('X-Frame-Options', 'DENY');
        $entetes->set('X-Content-Type-Options', 'nosniff');
        $entetes->set('Referrer-Policy', 'same-origin');
        $entetes->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }
}
