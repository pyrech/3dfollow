<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Data;

use App\Entity\Filament;
use App\Entity\PrintObject;
use App\Entity\PrintRequest;
use App\Entity\User;
use Vich\UploaderBundle\Storage\StorageInterface;

class Exporter
{
    public function __construct(
        private readonly StorageInterface $storage,
    ) {
    }

    public function export(User $user): string
    {
        $name = tempnam(sys_get_temp_dir(), '3dfollow-export-');

        if (false === $name) {
            throw new \RuntimeException('Could not create the archive file.');
        }

        $archive = $this->buildArchive($name);

        $this->exportAccount($user, $archive);
        $this->exportFilament($user, $archive);
        $this->exportPrintObjects($user, $archive);
        $this->exportTeam($user, $archive);
        $this->exportPrintRequests($user, $archive);

        $archive->close();

        return $name;
    }

    private function buildArchive(string $name): \ZipArchive
    {
        $archive = new \ZipArchive();

        // tempnam() creates an empty file, which ZipArchive refuses to open without OVERWRITE
        if (true !== $archive->open($name, \ZipArchive::OVERWRITE)) {
            throw new \RuntimeException('Could not generate archive.');
        }

        $archive->addFromString('README.txt', 'This archive contains all your data from 3D Follow and was generated at ' . (new \DateTime())->format('Y-m-d H:i:s'));

        return $archive;
    }

    /**
     * @see https://stackoverflow.com/a/30533173/1917092
     *
     * @param array<string,bool|float|int|string|null>[] $data
     */
    private function addCsvToArchive(\ZipArchive $archive, string $filename, array $data): void
    {
        if (!$data) {
            return;
        }

        // Let use a threshold of 1 MB (1024 * 1024)
        $fd = fopen('php://temp/maxmemory:1048576', 'w');
        if (false === $fd) {
            throw new \RuntimeException('Fail to fopen csv');
        }

        fputcsv($fd, array_keys($data[0]), escape: '');
        foreach ($data as $row) {
            fputcsv($fd, $row, escape: '');
        }

        rewind($fd);
        $csv = stream_get_contents($fd);
        fclose($fd); // releases the memory (or tempfile)

        if ($csv) {
            $archive->addFromString($filename, $csv);
        }
    }

    private function exportAccount(User $user, \ZipArchive $archive): void
    {
        $this->addCsvToArchive($archive, 'account.csv', [
            [
                'username' => $user->getUsername(),
                'has 3D printer' => $user->getIsPrinter() ? 'yes' : 'no',
                'registered at' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
                'preferred language' => $user->getDefaultLocale(),
            ],
        ]);
    }

    private function exportFilament(User $user, \ZipArchive $archive): void
    {
        $this->addCsvToArchive($archive, 'filaments.csv', $user->getFilaments()->map(static function (Filament $filament) {
            return [
                'filament' => $filament->getName(),
                'weight (g)' => $filament->getWeight(),
                'price' => $filament->getPrice(),
                'density (g/cm³)' => $filament->getDensity(),
                'diameter (mm)' => $filament->getDiameter(),
                'weight used outside 3dfollow (g)' => $filament->getWeightUsed(),
                'pourcentage used' => $filament->computeUsagePercentage(),
                'comment' => $filament->getComment(),
            ];
        })->toArray());
    }

    private function exportPrintObjects(User $user, \ZipArchive $archive): void
    {
        $storage = $this->storage;

        $this->addCsvToArchive($archive, 'prints.csv', $user->getPrintObjects()->map(static function (PrintObject $printObject) use ($archive, $storage) {
            $filament = $printObject->getFilament();
            $printedAt = $printObject->getPrintedAt();
            $gcode = $printObject->getGCode();
            $gcodeFilename = '';

            if ($gcode && $gcode->getName()) {
                $path = $storage->resolvePath($printObject, 'gCodeFile');

                if ($path) {
                    $gcodeFilename = 'uploads/' . $gcode->getName();
                    $archive->addFile($path, $gcodeFilename);
                }
            }

            return [
                'name' => $printObject->getName(),
                'filament' => $filament ? $filament->getName() : '',
                'gcode file' => $gcodeFilename,
                'quantity' => $printObject->getQuantity(),
                'weight (g)' => $printObject->getWeight(),
                'length (m)' => $printObject->getLength(),
                'cost' => $printObject->getCost(),
                'print date' => $printedAt ? $printedAt->format('Y-m-d H:i:s') : '',
            ];
        })->toArray());
    }

    private function exportTeam(User $user, \ZipArchive $archive): void
    {
        $team = $user->getTeamCreated();

        if (!$team) {
            return;
        }

        $this->addCsvToArchive($archive, 'group.csv', $team->getMembers()->map(static function (User $user) {
            return [
                'member username' => $user->getUsername(),
                'print requests count' => $user->getPrintRequests()->count(),
            ];
        })->toArray());
    }

    private function exportPrintRequests(User $user, \ZipArchive $archive): void
    {
        $this->addCsvToArchive($archive, 'requests.csv', $user->getPrintRequests()->map(static function (PrintRequest $printRequest) {
            $createdAt = $printRequest->getCreatedAt();

            return [
                'name' => $printRequest->getName(),
                'link' => $printRequest->getLink(),
                'quantity' => $printRequest->getQuantity(),
                'prints' => implode(', ', $printRequest->getPrintObjects()->map(static function (PrintObject $printObject) {
                    return $printObject->getName();
                })->toArray()),
                'is printed' => $printRequest->getIsPrinted() ? 'yes' : 'no',
                'request date' => $createdAt->format('Y-m-d H:i:s'),
                'comment' => $printRequest->getComment(),
            ];
        })->toArray());
    }
}
