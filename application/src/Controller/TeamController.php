<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Controller;

use App\Entity\Team;
use App\Entity\User;
use App\Pagination\Pagination;
use App\Repository\PrintRequestRepository;
use App\Repository\TeamRepository;
use App\Team\InvitationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\TokenGenerator\TokenGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Exception\InvalidCsrfTokenException;

#[Route(path: '/team', name: 'team_')]
class TeamController extends AbstractController
{
    #[Route(path: '', name: 'index', methods: ['GET'])]
    #[IsGranted('ROLE_PRINTER')]
    public function index(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('team/index.html.twig', [
            'team' => $user->getTeamCreated(),
        ]);
    }

    #[Route(path: '/print-requests', name: 'print_requests', methods: ['GET'])]
    #[IsGranted('ROLE_PRINTER')]
    public function printRequests(PrintRequestRepository $printRequestRepository, Pagination $pagination): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $team = $user->getTeamCreated();

        $qb = $team ? $printRequestRepository->getQueryBuilderForTeam($team) : null;

        return $this->render('team/print_requests.html.twig', [
            'pagination' => $qb ? $pagination->create($qb) : null,
        ]);
    }

    #[Route(path: '/generate-join-token', name: 'generate_join_token', methods: ['POST'])]
    #[IsGranted('ROLE_PRINTER')]
    #[IsCsrfTokenValid('team_generate_join_token', tokenKey: 'token')]
    public function generateJoinToken(
        EntityManagerInterface $entityManager,
        TokenGeneratorInterface $tokenGenerator,
        ?InvalidCsrfTokenException $invalidCsrfToken = null,
    ): Response {
        if ($invalidCsrfToken) {
            $this->addFlash('danger', 'common.csrf_token_error');

            return $this->redirectToRoute('team_index');
        }

        /** @var User $user */
        $user = $this->getUser();
        $team = $user->getTeamCreated();

        if (!$team) {
            $team = new Team();
            $user->setTeamCreated($team);
        }

        $team->setJoinToken($tokenGenerator->generateToken());

        $entityManager->flush();

        return $this->redirectToRoute('team_index');
    }

    #[Route(path: '/join/{token}', name: 'join', methods: ['GET'])]
    public function join(
        TeamRepository $repository,
        InvitationManager $invitationManager,
        Request $request,
        string $token,
    ): Response {
        $team = $repository->findOneByJoinToken($token);

        if (!$team) {
            throw $this->createNotFoundException('Unknown token');
        }

        if (!$this->getUser()) {
            $invitationManager->prepareToJoin($request, $team);
        }

        return $this->render('team/join.html.twig', [
            'team' => $team,
        ]);
    }

    #[Route(path: '/join/{token}', name: 'confirm_join', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid('team_confirm_join')]
    public function confirmJoin(
        TeamRepository $repository,
        InvitationManager $invitationManager,
        Request $request,
        string $token,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $team = $repository->findOneByJoinToken($token);

        if (!$team) {
            throw $this->createNotFoundException('Unknown token');
        }

        $invitationManager->join($request, $user, $team);

        return $this->redirectToRoute('dashboard_index');
    }
}
