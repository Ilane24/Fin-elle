<?php

namespace App\Command;

use App\Entity\Departement;
use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:creer-admin', description: 'Crée le premier compte administrateur (mise en production)')]
class CreerAdminCommand extends Command
{
    public const MOT_DE_PASSE_PAR_DEFAUT = 'Admin2026';

    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private DepartementRepository $departements,
        private UserPasswordHasherInterface $hasher,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] private string $domaine,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('par-defaut', null, InputOption::VALUE_NONE, 'Crée admin@<domaine> avec le mot de passe provisoire Admin2026, à changer à la première connexion');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title("Création d'un compte administrateur");
        $parDefaut = (bool) $input->getOption('par-defaut');

        if ($parDefaut) {
            [$email, $prenom, $nom, $fonction, $nomDepartement, $motDePasse] = ['admin@'.$this->domaine, 'Administrateur', "Fin'Elle", "Administrateur de l'application", 'IT (Informatique Technology)', self::MOT_DE_PASSE_PAR_DEFAUT];
        } else {
            $email = mb_strtolower(trim((string) $io->ask('Adresse e-mail professionnelle')));
            $prenom = trim((string) $io->ask('Prénom'));
            $nom = trim((string) $io->ask('Nom'));
            $fonction = trim((string) $io->ask('Fonction', 'Administrateur'));
            $nomDepartement = trim((string) $io->ask('Département', 'IT (Informatique Technology)'));
            $motDePasse = (string) $io->askHidden('Mot de passe (8 caractères minimum, au moins un chiffre)');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $this->utilisateurs->findOneBy(['email' => $email])) {
            $io->error(sprintf('Adresse e-mail invalide ou déjà utilisée (%s).', $email));

            return Command::FAILURE;
        }
        if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse) || $prenom === '' || $nom === '') {
            $io->error('Informations incomplètes ou mot de passe trop faible.');

            return Command::FAILURE;
        }

        $departement = $this->departements->findOneBy(['nom' => $nomDepartement]);
        if ($departement === null) {
            $departement = new Departement($nomDepartement);
            $this->em->persist($departement);
        }

        $admin = (new Utilisateur())
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setEmail($email)
            ->setFonction($fonction)
            ->setRole('ROLE_ADMIN')
            ->setDepartement($departement)
            ->setMotDePasseProvisoire($parDefaut);
        $admin->setMotDePasse($this->hasher->hashPassword($admin, $motDePasse));
        $this->em->persist($admin);
        $this->em->flush();

        $io->success($parDefaut
            ? sprintf('Administrateur par défaut créé : %s / %s. Ce mot de passe provisoire devra être changé à la première connexion.', $email, $motDePasse)
            : sprintf('Administrateur %s créé. Connectez-vous avec %s : la signature sera demandée à la première connexion.', $admin->getNomComplet(), $email));

        return Command::SUCCESS;
    }
}
