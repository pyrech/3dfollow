<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Twig;

use App\Entity\Changelog;
use App\Entity\User;
use App\Repository\ChangelogRepository;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class ChangelogExtension
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private ChangelogRepository $changelogRepository,
    ) {
    }

    /**
     * @return Changelog[]
     */
    #[AsTwigFunction('get_new_changelogs')]
    public function getNew(): array
    {
        $token = $this->tokenStorage->getToken();

        if (!$token) {
            return [];
        }

        $user = $token->getUser();

        if (!$user instanceof User) {
            return [];
        }

        return $this->changelogRepository->getNewChangelogs($user->getLastChangelogSeenAt() ?: $user->getCreatedAt());
    }
}
