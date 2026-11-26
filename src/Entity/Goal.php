<?php

namespace App\Entity;

use App\Repository\GoalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: GoalRepository::class)]
class Goal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'goals')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 120)]
    private ?string $name = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $targetAmount = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $currentAmount = '0.00';

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $deadline = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getTargetAmount(): string
    {
        return $this->targetAmount;
    }

    public function setTargetAmount(string|float|int $targetAmount): self
    {
        $this->targetAmount = number_format((float) $targetAmount, 2, '.', '');

        return $this;
    }

    public function getCurrentAmount(): string
    {
        return $this->currentAmount;
    }

    public function setCurrentAmount(string|float|int $currentAmount): self
    {
        $this->currentAmount = number_format((float) $currentAmount, 2, '.', '');

        return $this;
    }

    public function getDeadline(): ?\DateTimeInterface
    {
        return $this->deadline;
    }

    public function setDeadline(?\DateTimeInterface $deadline): self
    {
        $this->deadline = $deadline instanceof \DateTimeImmutable
            ? \DateTime::createFromImmutable($deadline)
            : $deadline;

        return $this;
    }

    public function getProgress(): int
    {
        $target = (float) $this->targetAmount;

        if ($target <= 0) {
            return 0;
        }

        return (int) min(100, round(((float) $this->currentAmount / $target) * 100));
    }

    #[Assert\Callback]
    public function validateAmounts(ExecutionContextInterface $context): void
    {
        if ((float) $this->currentAmount > (float) $this->targetAmount) {
            $context->buildViolation('Le montant actuel ne peut pas depasser le montant cible.')
                ->atPath('currentAmount')
                ->addViolation();
        }
    }
}
