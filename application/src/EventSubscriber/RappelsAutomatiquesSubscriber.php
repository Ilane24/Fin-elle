<?php

namespace App\EventSubscriber;

use App\Service\RappelsAchats;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class RappelsAutomatiquesSubscriber implements EventSubscriberInterface
{
    private const INTERVALLE_SECONDES = 900;

    public function __construct(
        private RappelsAchats $rappels,
        #[Autowire(service: 'cache.app')] private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'executer'];
    }

    public function executer(TerminateEvent $event): void
    {
        $repere = $this->cache->getItem('rappels_achats_dernier_passage');
        if ($repere->isHit()) {
            return;
        }
        $repere->set(time())->expiresAfter(self::INTERVALLE_SECONDES);
        $this->cache->save($repere);

        try {
            $this->rappels->executer();
        } catch (\Throwable $erreur) {
            $this->logger->error('Rappels des achats impossibles', ['erreur' => $erreur->getMessage()]);
        }
    }
}
