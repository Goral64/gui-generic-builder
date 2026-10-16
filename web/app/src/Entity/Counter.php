<?php
/**
 * GUI-Generic Builder
 * Counter.php — encja Doctrine dla globalnych liczników
 * @author Goral64
 */

namespace App\Entity;

use App\Repository\CounterRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CounterRepository::class)]
#[ORM\Table(name: 'counters')]
class Counter
{
    #[ORM\Id]
    #[ORM\Column(length: 50)]
    private string $name = '';

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $value = 0;

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }

    public function getValue(): int { return $this->value; }
    public function setValue(int $value): static { $this->value = $value; return $this; }
    public function increment(): static { $this->value++; return $this; }
}