<?php

namespace App\Form;

use App\Entity\RecurringTransaction;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class RecurringTransactionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', ChoiceType::class, [
                'label' => 'Type',
                'choices' => [
                    'Revenu' => 'income',
                    'Depense' => 'expense',
                ],
            ])
            ->add('amount', MoneyType::class, [
                'label' => 'Montant',
                'currency' => $options['currency'],
                'attr' => ['min' => '1', 'step' => '0.01'],
                'constraints' => [new Assert\NotBlank(), new Assert\Positive()],
            ])
            ->add('category', ChoiceType::class, [
                'label' => 'Categorie',
                'choices' => [
                    'Salaire' => 'Salary',
                    'Loyer / logement' => 'Bills',
                    'Abonnement' => 'Subscription',
                    'Transport' => 'Transport',
                    'Loisirs' => 'Entertainment',
                    'Autre' => 'Other',
                ],
            ])
            ->add('frequency', ChoiceType::class, [
                'label' => 'Frequence',
                'choices' => [
                    'Chaque semaine' => 'weekly',
                    'Chaque mois' => 'monthly',
                    'Chaque annee' => 'yearly',
                ],
            ])
            ->add('nextRunAt', DateType::class, [
                'label' => 'Prochaine execution',
                'widget' => 'single_text',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['maxlength' => 255],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RecurringTransaction::class,
            'currency' => 'TND',
        ]);
        $resolver->setAllowedTypes('currency', 'string');
    }
}
