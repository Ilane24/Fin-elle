<?php

namespace App\Command;

use App\Service\RappelsAchats;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:rappels-achats', description: 'Envoie les rappels et les alertes du délai d\'achat de 72 h')]
class RappelsAchatsCommand extends Command
{
    public function __construct(private RappelsAchats $rappels)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $resultat = $this->rappels->executer();
        (new SymfonyStyle($input, $output))->success(sprintf('%d rappel(s) et %d alerte(s) de retard envoyé(s).', $resultat['rappels'], $resultat['retards']));

        return Command::SUCCESS;
    }
}
