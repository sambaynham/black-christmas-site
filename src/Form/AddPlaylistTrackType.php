<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Choice;

final class AddPlaylistTrackType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Track name'])
            ->add('spotifyTrackUri', TextType::class, ['label' => 'Spotify track URI', 'required' => false])
            ->add('trackNumber', IntegerType::class, ['required' => false])
            ->add('durationMs', IntegerType::class, ['label' => 'Duration (milliseconds)', 'required' => false])
            ->add('explicit', CheckboxType::class, ['required' => false])
            ->add('existingArtist', TextType::class, $this->suggestions(
                label: 'Find an existing artist',
                listId: 'artist-suggestions',
                choices: $options['artist_choices'],
            ))
            ->add('artistName', TextType::class, ['label' => 'New artist name', 'required' => false])
            ->add('artistUri', TextType::class, ['label' => 'New artist Spotify URI', 'required' => false])
            ->add('existingAlbum', TextType::class, $this->suggestions(
                label: 'Find an existing album',
                listId: 'album-suggestions',
                choices: $options['album_choices'],
            ))
            ->add('albumName', TextType::class, ['label' => 'New album name', 'required' => false])
            ->add('albumUri', TextType::class, ['label' => 'New album Spotify URI', 'required' => false])
            ->add('albumImageUrl', TextType::class, ['label' => 'New album image URL', 'required' => false])
            ->add('albumReleaseDate', DateType::class, [
                'label' => 'New album release date',
                'input' => 'datetime_immutable',
                'widget' => 'single_text',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AddPlaylistTrackInput::class,
            'csrf_token_id' => 'playlist_add_track',
            'artist_choices' => [],
            'album_choices' => [],
        ]);
        $resolver->setAllowedTypes('artist_choices', 'string[]');
        $resolver->setAllowedTypes('album_choices', 'string[]');
    }

    private function suggestions(string $label, string $listId, array $choices): array
    {
        return [
            'label' => $label,
            'required' => false,
            'attr' => ['list' => $listId, 'autocomplete' => 'off'],
            'constraints' => [new Choice(choices: $choices, message: 'Choose a matching suggestion or leave this blank.')],
        ];
    }
}
