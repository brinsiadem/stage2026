<?php

namespace App\Form;

use App\Entity\Budget;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class BudgetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('category', ChoiceType::class, [
                'label' => 'Categorie',
                'choices' => [
                    'Alimentation' => 'Food',
                    'Transport' => 'Transport',
                    'Logement / factures' => 'Bills',
                    'Loisirs' => 'Entertainment',
                    'Achats' => 'Shopping',
                    'Sante' => 'Health',
                    'Education' => 'Education',
                ],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('monthlyLimit', MoneyType::class, [
                'label' => 'Budget mensuel',
                'currency' => $options['currency'],
                'attr' => ['min' => '1', 'step' => '0.01'],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Positive(),
                ],
            ])
            ->add('month', DateType::class, [
                'label' => 'Mois',
                'widget' => 'single_text',
                'help' => 'Choisissez n importe quel jour du mois cible.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Budget::class,
            'currency' => 'TND',
        ]);
        $resolver->setAllowedTypes('currency', 'string');
    }
}
