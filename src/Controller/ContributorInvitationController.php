<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\User\Service\Interfaces\ContributorInvitationServiceInterface;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_ADMIN')]
final class ContributorInvitationController extends AbstractController
{
    public function __construct(private readonly ContributorInvitationServiceInterface $invitations)
    {
    }

    #[Route('/manage/invitations', name: 'contributor_invitation_manage', methods: ['GET', 'POST'])]
    public function manage(Request $request): Response
    {
        $form = $this->createFormBuilder(options: ['csrf_token_id' => 'contributor_invitation_issue'])
            ->add('email', EmailType::class, [
                'attr' => ['maxlength' => 254],
                'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)],
            ])
            ->getForm();
        $form->handleRequest(request: $request);
        $code = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $code = $this->invitations->issue(email: $form->getData()['email']);
        }

        return $this->render(view: 'user/invitations.html.twig', parameters: [
            'form' => $form,
            'code' => $code,
            'invitations' => $this->invitations->recent(),
            'now' => new DateTimeImmutable(),
        ]);
    }

    #[Route('/manage/invitations/{id}/revoke', name: 'contributor_invitation_revoke', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function revoke(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(id: 'contributor_invitation_revoke_' . $id, token: $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ($id > 2147483647 || !$this->invitations->revoke(id: $id)) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute(route: 'contributor_invitation_manage', status: Response::HTTP_SEE_OTHER);
    }
}
