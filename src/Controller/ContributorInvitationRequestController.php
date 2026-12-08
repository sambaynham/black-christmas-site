<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\User\Service\Interfaces\ContributorInvitationServiceInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

final class ContributorInvitationRequestController extends AbstractController
{
    public function __construct(
        private readonly ContributorInvitationServiceInterface $invitations,
        #[Autowire(service: 'limiter.contributor_invitation_request')]
        private readonly RateLimiterFactoryInterface $requestLimiter,
    ) {
    }

    #[Route('/request-invitation', name: 'contributor_invitation_request', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $form = $this->createFormBuilder(options: ['csrf_token_id' => 'contributor_invitation_request'])
            ->add('email', EmailType::class, [
                'attr' => ['autocomplete' => 'email', 'maxlength' => 254],
                'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)],
            ])
            ->getForm();
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $this->requestLimiter->create(key: $request->getClientIp() ?? 'unknown')->consume();
            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(
                    retryAfter: max(1, $limit->getRetryAfter()->getTimestamp() - time()),
                    message: 'Too many invitation requests. Try again later.',
                );
            }

            $this->invitations->requestInvitation(email: $form->getData()['email']);
            $this->addFlash(type: 'contributor_invitation_requested', message: 'Thank you. Invitation requests are reviewed by an admin.');

            return $this->redirectToRoute(route: 'contributor_invitation_request', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(view: 'user/request-invitation.html.twig', parameters: ['form' => $form]);
    }
}
