<?php

namespace App\Command;

use App\Entity\Symbol;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:create-symbols', description: 'Import company symbols from the bundled CSV file')]
final class CreateSymbolsCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, #[Autowire('%kernel.project_dir%')] private string $projectDir)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = new \SplFileObject($this->projectDir.'/storage/symbols.csv');
        $count = 0;
        while (!$file->eof()) {
            $fields = explode('|', trim($file->fgets()));
            if (count($fields) < 3 || $fields[0] === '') {
                continue;
            }
            if ($this->em->getRepository(Symbol::class)->findOneBy(['symbol' => $fields[0]])) {
                continue;
            }
            $this->em->persist((new Symbol())->setSymbol($fields[0])->setName($fields[1])->setMarket($fields[2]));
            if (++$count % 100 === 0) {
                $this->em->flush();
                $this->em->clear();
            }
        }
        $this->em->flush();
        $output->writeln(sprintf('Imported %d symbols.', $count));
        return Command::SUCCESS;
    }
}
