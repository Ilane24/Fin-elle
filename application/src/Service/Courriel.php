<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class Courriel
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_FROM)%')] private string $expediteur,
    ) {
    }

    public function envoyer(Utilisateur $destinataire, string $message, ?Demande $demande = null): void
    {
        $lien = $demande?->id
            ? $this->urls->generate('demande', ['id' => $demande->id], UrlGeneratorInterface::ABSOLUTE_URL)
            : $this->urls->generate('notifications', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $email = (new TemplatedEmail())
            ->from(new Address($this->expediteur, "Fin'Elle"))
            ->to(new Address($destinataire->getEmail(), $destinataire->getNomComplet()))
            ->subject("Fin'Elle · ".($demande ? $demande->reference.' · ' : '').mb_strimwidth($message, 0, 80, '…'))
            ->htmlTemplate('email/notification.html.twig')
            ->textTemplate('email/notification.txt.twig')
            ->context(['destinataire' => $destinataire, 'message' => $message, 'demande' => $demande, 'lien' => $lien]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error("Envoi d'e-mail impossible", ['destinataire' => $destinataire->getEmail(), 'erreur' => $erreur->getMessage()]);
        }
    }
}
