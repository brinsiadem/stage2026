<?php

namespace App\Form;

use App\Entity\Goal;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class GoalType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event): void {
                $data = $event->getData();

                if (!is_array($data)) {
                    return;
                }

                foreach (['targetAmount', 'currentAmount'] as $field) {
                    if (isset($data[$field]) && is_string($data[$field])) {
                        $data[$field] = str_replace([' ', ','], ['', '.'], $data[$field]);
                    }
                }

                $event->setData($data);
            })
            ->add('name', TextType::class, [
                'label' => 'Objectif',
                'help' => 'Donnez un nom clair et mesurable a votre objectif.',
                'attr' => [
                    'maxlength' => 120,
                    'placeholder' => 'Ex: Acheter une voiture',
                ],
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Le nom de l objectif est obligatoire.']),
                    new Assert\Length([
                        'min' => 3,
                        'max' => 120,
                        'minMessage' => 'Le nom doit contenir au moins 3 caracteres.',
                        'maxMessage' => 'Le nom ne peut pas depasser 120 caracteres.',
                    ]),
                ],
            ])
            ->add('targetAmount', MoneyType::class, [
                'label' => 'Montant cible',
                'currency' => 'TND',
                'help' => 'Montant total a atteindre.',
                'invalid_message' => 'Entrez un montant cible valide.',
                'attr' => [
                    'min' => '1',
                    'max' => '1000000',
                    'step' => '0.01',
                    'placeholder' => 'Ex: 12000.00',
                ],
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Le montant cible est obligatoire.']),
                    new Assert\Positive(['message' => 'Le montant cible doit etre superieur a 0.']),
                    new Assert\LessThanOrEqual([
                        'value' => 1000000,
                        'message' => 'Le montant cible ne peut pas depasser 1 000 000 TND.',
                    ]),
                ],
            ])
            ->add('currentAmount', MoneyType::class, [
                'label' => 'Montant actuel',
                'currency' => 'TND',
                'help' => 'Montant deja disponible pour cet objectif.',
                'invalid_message' => 'Entrez un montant actuel valide.',
                'attr' => [
                    'min' => '0',
                    'max' => '1000000',
                    'step' => '0.01',
                    'placeholder' => 'Ex: 1500.00',
                ],
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Le montant actuel est obligatoire.']),
                    new Assert\PositiveOrZero(['message' => 'Le montant actuel ne peut pas etre negatif.']),
                    new Assert\LessThanOrEqual([
                        'value' => 1000000,
                        'message' => 'Le montant actuel ne peut pas depasser 1 000 000 TND.',
                    ]),
                ],
            ])
            ->add('deadline', DateType::class, [
                'label' => 'Date limite',
                'required' => false,
                'widget' => 'single_text',
                'help' => 'Optionnel, mais utile pour calculer votre rythme d epargne.',
                'constraints' => [
                    new Assert\GreaterThanOrEqual([
                        'value' => 'today',
                        'message' => 'La date limite doit etre aujourd hui ou plus tard.',
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Goal::class]);
    }
}
