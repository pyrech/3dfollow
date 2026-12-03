<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert changelog items from the "array" type (PHP serialized, removed in DBAL 4) to JSON.';
    }

    public function up(Schema $schema): void
    {
        foreach ($this->connection->fetchAllKeyValue('SELECT id, items FROM changelog') as $id => $items) {
            $this->addSql('UPDATE changelog SET items = :items WHERE id = :id', [
                'id' => $id,
                'items' => json_encode(unserialize($items, ['allowed_classes' => false]), \JSON_THROW_ON_ERROR),
            ]);
        }

        $this->addSql('ALTER TABLE changelog ALTER items TYPE JSON USING items::json');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE changelog ALTER items TYPE TEXT');

        foreach ($this->connection->fetchAllKeyValue('SELECT id, items FROM changelog') as $id => $items) {
            $this->addSql('UPDATE changelog SET items = :items WHERE id = :id', [
                'id' => $id,
                'items' => serialize(json_decode($items, true, flags: \JSON_THROW_ON_ERROR)),
            ]);
        }
    }
}
