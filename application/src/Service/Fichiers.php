<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class Fichiers
{
    private const TYPES_ACCEPTES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    private const TAILLE_MAX = 5 * 1024 * 1024;

    public function __construct(#[Autowire('%kernel.project_dir%/var/fichiers')] private string $dossier)
    {
    }

    public function verifier(?UploadedFile $fichier, bool $obligatoire): ?string
    {
        if ($fichier === null) {
            return $obligatoire ? 'Joignez le fichier (PDF, JPG ou PNG).' : null;
        }
        if (!$fichier->isValid() || $fichier->getSize() > self::TAILLE_MAX) {
            return 'Le fichier est trop volumineux (5 Mo maximum).';
        }
        if (!isset(self::TYPES_ACCEPTES[$fichier->getMimeType()])) {
            return 'Seuls les fichiers PDF, JPG et PNG sont acceptés.';
        }

        return null;
    }

    public function enregistrer(UploadedFile $fichier, string $prefixe): string
    {
        $nom = sprintf('%s_%s.%s', $prefixe, bin2hex(random_bytes(6)), self::TYPES_ACCEPTES[$fichier->getMimeType()]);
        $fichier->move($this->dossier, $nom);

        return $nom;
    }

    public function chemin(string $nom): ?string
    {
        $chemin = $this->dossier.'/'.basename($nom);

        return is_file($chemin) ? $chemin : null;
    }
}
