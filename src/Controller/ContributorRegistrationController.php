<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\User\Service\Interfaces\ContributorInvitationServiceInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

final class ContributorRegistrationController extends AbstractController
{
    public function __construct(
        private readonly ContributorInvitationServiceInterface $invitations,
        #[Autowire(service: 'limiter.contributor_registration')]
        private readonly RateLimiterFactoryInterface $registrationLimiter,
    ) {
    }

    #[Route('/register', name: 'contributor_register', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute(route: 'user_account');
        }

        $form = $this->createFormBuilder(options: ['csrf_token_id' => 'contributor_register'])
            ->add('email', EmailType::class, [
                'attr' => ['autocomplete' => 'email', 'maxlength' => 254],
                'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)],
            ])
            ->add('code', PasswordType::class, [
                'label' => 'Invitation code',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 64, 'spellcheck' => 'false'],
                'constraints' => [new Assert\NotBlank(), new Assert\Regex(pattern: '/\A[a-f0-9]{64}\z/')],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'options' => ['attr' => ['autocomplete' => 'new-password']],
                'first_options' => ['label' => 'Password'],
                'second_options' => ['label' => 'Confirm password'],
                'invalid_message' => 'Passwords must match.',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 15, max: 4096)],
            ])
            ->getForm();
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $this->registrationLimiter->create(key: $request->getClientIp() ?? 'unknown')->consume();
            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(
                    retryAfter: max(1, $limit->getRetryAfter()->getTimestamp() - time()),
                    message: 'Too many registration attempts. Try again later.',
                );
            }

            $data = $form->getData();
            if ($this->invitations->register(email: $data['email'], code: $data['code'], password: $data['password'])) {
                $this->addFlash(type: 'contributor_registered', message: 'Your contributor account is ready. Sign in to continue.');

                return $this->redirectToRoute(route: 'user_login', status: Response::HTTP_SEE_OTHER);
            }

            $form->addError(error: new FormError(message: 'Registration failed. Check your invitation code and email address.'));
        }

        return $this->render(view: 'user/register.html.twig', parameters: ['form' => $form]);
    }
}
