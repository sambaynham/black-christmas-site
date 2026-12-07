<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ConfirmRemovalType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('confirm', CheckboxType::class, ['label' => $options['confirmation_label']])
            ->add('purge', CheckboxType::class, [
                'label' => $options['purge_label'],
                'required' => false,
                'help' => $options['purge_help'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RemovalConfirmationInput::class,
            'confirmation_label' => 'Yes, I really want to remove this track',
            'purge_label' => 'Purge track',
            'purge_help' => 'Permanently delete this track from the catalogue and remove every occurrence from all playlists.',
        ]);
    }
}
