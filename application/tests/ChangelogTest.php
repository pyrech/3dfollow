<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests;

use App\Entity\Changelog;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ChangelogTest extends WebTestCase
{
    use HelperTrait;

    private const UPDATE_SEEN_URL = '/changelog/update-seen';

    public function testUpdateSeen(): void
    {
        $client = static::createClient();
        $client->followRedirects();

        $this->createUser('luke');
        $changelog = new Changelog();
        $changelog->setDate(new \DateTime('+1 minute'));
        $changelog->setItems(['New feature']);
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->persist($changelog);
        $em->flush();

        $this->logIn($client, 'luke');

        $this->assertSelectorExists('#dialog-latest-changes');

        // The token is sent by the inline script of the dialog
        $html = $client->getResponse()->getContent();
        $this->assertSame(1, preg_match("{_token: '([^']+)'}", $html, $matches));

        $client->request('POST', self::UPDATE_SEEN_URL, ['_token' => $matches[1]]);

        $this->assertResponseStatusCodeSame(204);
        $this->assertNotNull($this->getUser('luke')->getLastChangelogSeenAt());
    }

    public function testUpdateSeenRequiresValidCsrfToken(): void
    {
        $client = static::createClient();
        $client->followRedirects();

        $this->createUser('luke');
        $this->logIn($client, 'luke');

        $client->request('POST', self::UPDATE_SEEN_URL, ['_token' => 'invalid']);

        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->getUser('luke')->getLastChangelogSeenAt());
    }
}
