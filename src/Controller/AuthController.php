<?php
// src/Controller/AuthController.php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class AuthController extends AbstractController
{
    #[Route('/', name: 'landing')]
    public function landing(): Response
    {
        // Redirect to dashboard if already logged in
        if ($this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }
        
        return $this->render('landing.html.twig');
    }

    #[Route('/login', name: 'login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        // Redirect to dashboard if already logged in
        if ($this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }

        // Get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();
        // Last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
        ]);
    }

    #[Route('/signup', name: 'signup', methods: ['GET', 'POST'])]
    public function signup(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager
    ): Response {
        // Redirect to dashboard if already logged in
        if ($this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }

        if ($request->isMethod('POST')) {
            $name = $request->request->get('name');
            $email = $request->request->get('email');
            $password = $request->request->get('password');

            // Validate input
            if (empty($name) || empty($email) || empty($password)) {
                $this->addFlash('error', 'All fields are required');
                return $this->render('signup.html.twig');
            }

            if (strlen($password) < 6) {
                $this->addFlash('error', 'Password must be at least 6 characters');
                return $this->render('signup.html.twig');
            }

            // Check if user already exists
            $existingUser = $entityManager->getRepository(User::class)
                ->findOneBy(['email' => $email]);

            if ($existingUser) {
                $this->addFlash('error', 'User with this email already exists');
                return $this->render('signup.html.twig');
            }

            // Create new user
            $user = new User();
            $user->setEmail($email);
            $user->setName($name);
            $hashedPassword = $passwordHasher->hashPassword($user, $password);
            $user->setPassword($hashedPassword);

            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', 'Account created successfully! Please login.');
            return $this->redirectToRoute('login');
        }

        return $this->render('signup.html.twig');
    }

    #[Route('/logout', name: 'logout')]
    public function logout(): void
    {
        // This method can be empty - it will be intercepted by the logout key on your firewall
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}

// ====================================================================
// src/Controller/DashboardController.php

namespace App\Controller;

use App\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'dashboard')]
    public function index(TicketRepository $ticketRepository): Response
    {
        $user = $this->getUser();
        $tickets = $ticketRepository->findBy(['user' => $user], ['createdAt' => 'DESC']);

        // Calculate statistics
        $total = count($tickets);
        $open = count(array_filter($tickets, fn($t) => $t->getStatus() === 'open'));
        $inProgress = count(array_filter($tickets, fn($t) => $t->getStatus() === 'in-progress'));
        $resolved = count(array_filter($tickets, fn($t) => $t->getStatus() === 'resolved'));

        $stats = [
            'total' => $total,
            'open' => $open,
            'inProgress' => $inProgress,
            'resolved' => $resolved,
        ];

        // Get recent tickets (last 5)
        $recentTickets = array_slice($tickets, 0, 5);

        return $this->render('dashboard.html.twig', [
            'stats' => $stats,
            'recentTickets' => $recentTickets,
        ]);
    }
}

// ====================================================================
// src/Controller/TicketController.php

namespace App\Controller;

use App\Entity\Ticket;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class TicketController extends AbstractController
{
    #[Route('/tickets', name: 'tickets_list')]
    public function list(TicketRepository $ticketRepository): Response
    {
        $user = $this->getUser();
        $tickets = $ticketRepository->findBy(
            ['user' => $user],
            ['createdAt' => 'DESC']
        );

        return $this->render('tickets/list.html.twig', [
            'tickets' => $tickets,
        ]);
    }

    #[Route('/tickets/new', name: 'tickets_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($request->isMethod('POST')) {
            $title = $request->request->get('title');
            $description = $request->request->get('description');
            $status = $request->request->get('status', 'open');

            if (empty($title) || empty($description)) {
                $this->addFlash('error', 'Title and description are required');
                return $this->render('tickets/form.html.twig');
            }

            $ticket = new Ticket();
            $ticket->setTitle($title);
            $ticket->setDescription($description);
            $ticket->setStatus($status);
            $ticket->setUser($this->getUser());

            $entityManager->persist($ticket);
            $entityManager->flush();

            $this->addFlash('success', 'Ticket created successfully');
            return $this->redirectToRoute('tickets_list');
        }

        return $this->render('tickets/form.html.twig');
    }

    #[Route('/tickets/edit/{id}', name: 'tickets_edit', methods: ['GET', 'POST'])]
    public function edit(
        int $id,
        Request $request,
        TicketRepository $ticketRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $ticket = $ticketRepository->find($id);

        if (!$ticket || $ticket->getUser() !== $this->getUser()) {
            throw $this->createNotFoundException('Ticket not found');
        }

        if ($request->isMethod('POST')) {
            $title = $request->request->get('title');
            $description = $request->request->get('description');
            $status = $request->request->get('status');

            if (empty($title) || empty($description)) {
                $this->addFlash('error', 'Title and description are required');
                return $this->render('tickets/edit.html.twig', ['ticket' => $ticket]);
            }

            $ticket->setTitle($title);
            $ticket->setDescription($description);
            $ticket->setStatus($status);
            $ticket->setUpdatedAt(new \DateTimeImmutable());

            $entityManager->flush();

            $this->addFlash('success', 'Ticket updated successfully');
            return $this->redirectToRoute('tickets_list');
        }

        return $this->render('tickets/edit.html.twig', [
            'ticket' => $ticket,
        ]);
    }

    #[Route('/tickets/delete/{id}', name: 'tickets_delete', methods: ['POST'])]
    public function delete(
        int $id,
        TicketRepository $ticketRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $ticket = $ticketRepository->find($id);

        if (!$ticket || $ticket->getUser() !== $this->getUser()) {
            throw $this->createNotFoundException('Ticket not found');
        }

        $entityManager->remove($ticket);
        $entityManager->flush();

        $this->addFlash('success', 'Ticket deleted successfully');
        return $this->redirectToRoute('tickets_list');
    }
}