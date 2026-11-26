<?php

namespace App\Service;

use App\Entity\Expense;
use App\Entity\Income;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CsvImportService
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return array{created: int, skipped: int}
     */
    public function import(UploadedFile $file, User $user, string $defaultType): array
    {
        $handle = fopen($file->getPathname(), 'rb');

        if (!$handle) {
            return ['created' => 0, 'skipped' => 0];
        }

        $created = 0;
        $skipped = 0;
        $headers = null;

        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            if (count($row) <= 1) {
                $row = str_getcsv(implode(',', $row));
            }

            if ($headers === null) {
                $headers = array_map(static fn (string $value): string => strtolower(trim($value)), $row);
                continue;
            }

            $data = array_combine($headers, $row);

            if (!is_array($data)) {
                ++$skipped;
                continue;
            }

            $amount = $this->extractAmount($data);
            $date = $this->extractDate($data);

            if ($amount === null || !$date) {
                ++$skipped;
                continue;
            }

            $type = $defaultType === 'auto' ? ($amount >= 0 ? 'income' : 'expense') : $defaultType;
            $category = $this->value($data, ['categorie', 'category', 'libelle', 'description']) ?: 'Other';
            $description = $this->value($data, ['description', 'libelle', 'label', 'details']);

            if ($type === 'income') {
                $entity = (new Income())
                    ->setUser($user)
                    ->setAmount(abs($amount))
                    ->setCurrency($user->getPreferredCurrency())
                    ->setCategory($category)
                    ->setDate($date)
                    ->setDescription($description);
            } else {
                $entity = (new Expense())
                    ->setUser($user)
                    ->setAmount(abs($amount))
                    ->setCurrency($user->getPreferredCurrency())
                    ->setCategory($category)
                    ->setDate($date)
                    ->setDescription($description);
            }

            $this->entityManager->persist($entity);
            ++$created;
        }

        fclose($handle);
        $this->entityManager->flush();

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** @param array<string, string> $data */
    private function extractAmount(array $data): ?float
    {
        $raw = $this->value($data, ['amount', 'montant', 'debit', 'credit']);

        if ($raw === null) {
            return null;
        }

        $value = str_replace([' ', ','], ['', '.'], $raw);

        return is_numeric($value) ? (float) $value : null;
    }

    /** @param array<string, string> $data */
    private function extractDate(array $data): ?\DateTimeInterface
    {
        $raw = $this->value($data, ['date', 'operation_date', 'date operation']);

        if (!$raw) {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $date = \DateTime::createFromFormat($format, $raw);
            if ($date instanceof \DateTimeInterface) {
                return $date;
            }
        }

        try {
            return new \DateTime($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, string> $data */
    private function value(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && trim($data[$key]) !== '') {
                return trim($data[$key]);
            }
        }

        return null;
    }
}
