<?php

namespace App\Twig;

use App\Entity\Utilisateur;
use App\Repository\NotificationRepository;
use App\Service\ChiffrementSignature;
use App\Service\MontantEnLettres;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    private array $images = [];

    public function __construct(
        private ChiffrementSignature $chiffrement,
        private NotificationRepository $notifications,
        private MontantEnLettres $lettres,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('fcfa', [$this, 'fcfa']),
            new TwigFilter('en_lettres', [$this, 'enLettres']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_signature', [$this, 'imageSignature']),
            new TwigFunction('notifications_non_lues', [$this, 'notificationsNonLues']),
        ];
    }

    public function fcfa(?int $montant): string
    {
        return $montant === null ? '—' : number_format($montant, 0, ',', ' ').' FCFA';
    }

    public function enLettres(?int $montant): string
    {
        return $montant === null ? '—' : $this->lettres->convertir($montant);
    }

    public function imageSignature(Utilisateur $utilisateur): ?string
    {
        $id = $utilisateur->getId();
        if (!array_key_exists($id, $this->images)) {
            $signature = $utilisateur->getSignature();
            $this->images[$id] = $signature ? $this->chiffrement->dechiffrer($signature->getImageChiffree(), $utilisateur) : null;
        }

        return $this->images[$id];
    }

    public function notificationsNonLues(Utilisateur $utilisateur): int
    {
        return $this->notifications->compterNonLues($utilisateur);
    }
}
