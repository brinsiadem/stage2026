<?php

namespace App\Form;

use App\Entity\Expense;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ExpenseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event): void {
                $data = $event->getData();

                if (!is_array($data)) {
                    return;
                }

                if (isset($data['amount']) && is_string($data['amount'])) {
                    $data['amount'] = str_replace([' ', ','], ['', '.'], $data['amount']);
                }

                $event->setData($data);
            })
            ->add('amount', MoneyType::class, [
                'label' => 'Montant',
                'currency' => $options['currency'],
                'help' => 'Montant exact de la depense.',
                'invalid_message' => 'Entrez un montant valide.',
                'attr' => [
                    'min' => '1',
                    'max' => '1000000',
                    'step' => '0.01',
                    'placeholder' => 'Ex: 250.00',
                ],
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Le montant est obligatoire.']),
                    new Assert\Positive(['message' => 'Le montant doit etre superieur a 0.']),
                    new Assert\LessThanOrEqual([
                        'value' => 1000000,
                        'message' => 'Le montant ne peut pas depasser 1 000 000.',
                    ]),
                ],
            ])
            ->add('category', ChoiceType::class, [
                'label' => 'Categorie',
                'placeholder' => 'Choisir une categorie',
                'help' => 'La categorie alimente la carte des depenses.',
                'choices' => [
                    'Alimentation' => 'Food',
                    'Transport' => 'Transport',
                    'Achats' => 'Shopping',
                    'Sante' => 'Health',
                    'Factures' => 'Bills',
                    'Education' => 'Education',
                    'Loisirs' => 'Entertainment',
                ],
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Choisissez une categorie.']),
                ],
            ])
            ->add('date', DateType::class, [
                'label' => 'Date',
                'widget' => 'single_text',
                'help' => 'Utilisez la date reelle de paiement.',
                'constraints' => [
                    new Assert\NotBlank(['message' => 'La date est obligatoire.']),
                    new Assert\LessThanOrEqual([
                        'value' => 'today',
                        'message' => 'La date ne peut pas etre dans le futur.',
                    ]),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'help' => 'Optionnel, maximum 255 caracteres.',
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'Note courte, reference, detail utile...',
                ],
                'constraints' => [
                    new Assert\Length([
                        'max' => 255,
                        'maxMessage' => 'La description ne peut pas depasser 255 caracteres.',
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Expense::class,
            'currency' => 'TND',
        ]);
        $resolver->setAllowedTypes('currency', 'string');
    }
}
