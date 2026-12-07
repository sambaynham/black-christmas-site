<?php

declare(strict_types=1);

namespace App\Form;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EditPlaylistTrackType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Track name'])
            ->add('spotifyTrackUri', TextType::class, ['label' => 'Spotify track URI', 'required' => false])
            ->add('artist', ChoiceType::class, [
                'choices' => $options['artists'],
                'choice_label' => static fn (Artist $artist): string => sprintf('%s (#%d)', $artist->getName(), $artist->getId()),
                'choice_value' => static fn (?Artist $artist): string => (string) $artist?->getId(),
            ])
            ->add('album', ChoiceType::class, [
                'choices' => $options['albums'],
                'choice_label' => static fn (Album $album): string => sprintf('%s (#%d)', $album->getName(), $album->getId()),
                'choice_value' => static fn (?Album $album): string => (string) $album?->getId(),
                'placeholder' => 'No album',
                'required' => false,
            ])
            ->add('trackNumber', IntegerType::class, ['required' => false, 'attr' => ['min' => 1]])
            ->add('durationMs', IntegerType::class, ['label' => 'Duration (milliseconds)', 'required' => false, 'attr' => ['min' => 0]])
            ->add('explicit', CheckboxType::class, ['required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EditPlaylistTrackInput::class,
            'csrf_token_id' => 'playlist_admin_edit_track',
            'artists' => [],
            'albums' => [],
        ]);
        $resolver->setAllowedTypes('artists', Artist::class . '[]');
        $resolver->setAllowedTypes('albums', Album::class . '[]');
    }
}
