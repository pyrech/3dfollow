<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Controller;

use App\Entity\PrintObject;
use App\Entity\User;
use App\Form\PrintObjectType;
use App\Pagination\Pagination;
use App\Repository\PrintObjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Pyrech\GcodeEstimator\Estimator;
use Pyrech\GcodeEstimator\Exception\FileNotReadable;
use Pyrech\GcodeEstimator\Exception\InvalidGcode;
use Pyrech\GcodeEstimator\Filament as EstimatorFilament;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vich\UploaderBundle\Storage\StorageInterface;

#[Route(path: '/print-object', name: 'print_object_')]
#[IsGranted('ROLE_PRINTER')]
class PrintObjectController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(path: '', name: 'index', methods: ['GET'])]
    public function index(PrintObjectRepository $printObjectRepository, Pagination $pagination): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $qb = $printObjectRepository->getQueryBuilderForUser($user);

        return $this->render('print_object/index.html.twig', [
            'pagination' => $pagination->create($qb),
        ]);
    }

    #[Route(path: '/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(StorageInterface $storage, TranslatorInterface $translator, Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $printObject = new PrintObject();
        $form = $this->createForm(PrintObjectType::class, $printObject, [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $printObject->setUser($user);

            if ($this->fillPrintProperties($storage, $printObject)) {
                $this->entityManager->persist($printObject);
                $this->entityManager->flush();

                return $this->redirectToRoute('print_object_index');
            }

            $form->addError(new FormError($translator->trans('validation.invalid_gcode', [], 'validators')));
        }

        return $this->render('print_object/new.html.twig', [
            'print_object' => $printObject,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(StorageInterface $storage, TranslatorInterface $translator, Request $request, PrintObject $printObject): Response
    {
        $this->assertUser($printObject);

        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(PrintObjectType::class, $printObject, [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($this->fillPrintProperties($storage, $printObject)) {
                $this->entityManager->flush();

                return $this->redirectToRoute('print_object_index');
            }

            $form->addError(new FormError($translator->trans('validation.invalid_gcode', [], 'validators')));
        }

        return $this->render('print_object/edit.html.twig', [
            'print_object' => $printObject,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsCsrfTokenValid(static function (array $args, Request $request): string {
        return 'delete-print-object-' . $request->attributes->getString('id');
    })]
    public function delete(PrintObject $printObject): Response
    {
        $this->assertUser($printObject);

        $this->entityManager->remove($printObject);
        $this->entityManager->flush();

        return $this->redirectToRoute('print_object_index');
    }

    private function assertUser(PrintObject $printObject): void
    {
        /** @var User|null $user */
        $user = $this->getUser();
        $printObjectUser = $printObject->getUser();

        if (!$user || !$printObjectUser || $user->getId() !== $printObjectUser->getId()) {
            throw $this->createNotFoundException('Current user does not have access to this object');
        }
    }

    private function fillPrintProperties(StorageInterface $storage, PrintObject $printObject): bool
    {
        if ($printObject->getWeight() && $printObject->getLength() && $printObject->getCost()) {
            return true;
        }

        $filament = $printObject->getFilament();

        if (!$filament) {
            return true;
        }

        $gCodePath = null;

        if ($gCodeFile = $printObject->getGCodeFile()) {
            $gCodePath = $gCodeFile->getRealPath();
        } elseif ($printObject->getGCode()) {
            $gCodePath = $storage->resolvePath($printObject, 'gCodeFile');
        }

        if (!$gCodePath) {
            return false;
        }

        $estimatorFilament = null;

        if ($printObject->getFilament()) {
            $estimatorFilament = new EstimatorFilament(
                (float) $filament->getDiameter(),
                (float) $filament->getDensity(),
                (float) $filament->getWeight(),
                (float) $filament->getPrice()
            );
        }

        try {
            $estimate = (new Estimator())->estimate($gCodePath, $estimatorFilament);
        } catch (FileNotReadable|InvalidGcode $e) {
            return false;
        }

        if (!$printObject->getWeight()) {
            $printObject->setWeight((string) $estimate->getWeight());
        }
        if (!$printObject->getLength()) {
            $printObject->setLength((string) $estimate->getLength());
        }
        if (!$printObject->getCost()) {
            $printObject->setCost((string) $estimate->getCost());
        }

        return true;
    }
}
