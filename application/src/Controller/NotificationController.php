<?php

namespace App\Controller;

use App\Repository\NotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class NotificationController extends AbstractController
{
    #[Route('/notifications', name: 'notifications')]
    public function index(NotificationRepository $notifications): Response
    {
        return $this->render('notification/index.html.twig', [
            'notifications' => $notifications->findBy(['destinataire' => $this->getUser()], ['le' => 'DESC'], 100),
        ]);
    }

    #[Route('/notifications/tout-lire', name: 'notifications_lues', methods: ['POST'])]
    public function toutLire(Request $request, NotificationRepository $notifications): Response
    {
        if ($this->isCsrfTokenValid('notifications', (string) $request->request->get('_token'))) {
            $notifications->marquerLues($this->getUser());
        }

        return $this->redirectToRoute('notifications');
    }
}
