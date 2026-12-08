<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\User\Domain\Dto\IssuedContributorInvitationDto;
use App\Services\User\Service\Interfaces\ContributorInvitationServiceInterface;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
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
        $form = $this->createIssueForm();
        $form->handleRequest(request: $request);
        $issued = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $issued = $this->invitations->issue(email: $form->getData()['email']);
            if ($issued === null) {
                $form->addError(error: new FormError(message: 'This email address is blocked.'));
            }
        }

        return $this->renderDashboard(form: $form, issued: $issued);
    }

    #[Route(
        '/manage/invitations/requests/{id}/{decision}',
        name: 'contributor_invitation_request_decide',
        requirements: ['id' => '[1-9][0-9]{0,9}', 'decision' => 'approve|deny'],
        methods: ['POST'],
    )]
    public function decide(int $id, string $decision, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(
            id: sprintf('contributor_invitation_request_%s_%d', $decision, $id),
            token: $request->request->getString('_token'),
        )) {
            throw $this->createAccessDeniedException();
        }

        if ($id > 2147483647) {
            throw $this->createNotFoundException();
        }

        if ($decision === 'approve') {
            $issued = $this->invitations->approveRequest(id: $id);
            if ($issued !== null) {
                return $this->renderDashboard(form: $this->createIssueForm(), issued: $issued);
            }
        } elseif ($this->invitations->denyRequest(id: $id)) {
            $this->addFlash(type: 'contributor_invitation_denied', message: 'Request denied and email address blocked.');

            return $this->redirectToRoute(route: 'contributor_invitation_manage', status: Response::HTTP_SEE_OTHER);
        }

        throw $this->createNotFoundException('The invitation request is no longer pending.');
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

    private function createIssueForm(): FormInterface
    {
        return $this->createFormBuilder(options: ['csrf_token_id' => 'contributor_invitation_issue'])
            ->add('email', EmailType::class, [
                'attr' => ['maxlength' => 254],
                'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)],
            ])
            ->getForm();
    }

    private function renderDashboard(FormInterface $form, ?IssuedContributorInvitationDto $issued): Response
    {
        return $this->render(view: 'user/invitations.html.twig', parameters: [
            'form' => $form,
            'issued' => $issued,
            'invitations' => $this->invitations->recent(),
            'requests' => $this->invitations->pendingRequests(),
            'blocked' => $this->invitations->blockedEmails(),
            'now' => new DateTimeImmutable(),
        ]);
    }
}
