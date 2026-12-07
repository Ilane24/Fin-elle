<?php

namespace App\Service;

use App\Entity\Demande;
use App\Repository\HistoriqueRepository;
use App\Repository\VisaRepository;
use Dompdf\Dompdf;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

class PdfFed
{
    public function __construct(
        private Environment $twig,
        private VisaRepository $visas,
        private HistoriqueRepository $historiques,
        #[Autowire('%kernel.project_dir%/public/images/logo-finelle.png')] private string $logo,
    ) {
    }

    public function generer(Demande $demande): string
    {
        $visas = [];
        foreach ($this->visas->findBy(['demande' => $demande]) as $visa) {
            $visas[$visa->niveau] = $visa;
        }

        $html = $this->twig->render('pdf/fed.html.twig', [
            'd' => $demande,
            'visas' => $visas,
            'historique' => $this->historiques->findBy(['demande' => $demande], ['le' => 'ASC', 'id' => 'ASC']),
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents($this->logo)),
        ]);

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }
}
