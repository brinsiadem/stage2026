<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

class CsvImportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', ChoiceType::class, [
                'label' => 'Type par defaut',
                'choices' => [
                    'Depenses' => 'expense',
                    'Revenus' => 'income',
                    'Detecter depuis le fichier' => 'auto',
                ],
            ])
            ->add('file', FileType::class, [
                'label' => 'Fichier CSV bancaire',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\File([
                        'maxSize' => '4M',
                        'mimeTypes' => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
                    ]),
                ],
            ]);
    }
}
