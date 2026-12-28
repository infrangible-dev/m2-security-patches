<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use RuntimeException;

/**
 * The patch files of Adobe. Each is loaded once and kept in var/infrangible/security_patches.
 */
class PatchFiles
{
    /** The directory in var. */
    public const DIRECTORY = 'infrangible/security_patches';

    /**
     * @param HttpClient $httpClient
     * @param Filesystem $filesystem
     */
    public function __construct(protected HttpClient $httpClient, protected Filesystem $filesystem)
    {
    }

    /**
     * Returns the content of a patch file, which has to match the checksum.
     *
     * @param string $url
     * @param string $checksum SHA-256
     *
     * @return string
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function getContent(string $url, string $checksum): string
    {
        if (preg_match('/^[0-9a-f]{64}$/', $checksum) !== 1) {
            throw new RuntimeException(sprintf('%s: no checksum', $url));
        }

        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $path = sprintf('%s/%s.diff', self::DIRECTORY, $checksum);

        if ($directory->isFile($path)) {
            $content = $directory->readFile($path);

            if (hash('sha256', $content) === $checksum) {
                return $content;
            }
        }

        $content = $this->httpClient->request($url);

        if (hash('sha256', $content) !== $checksum) {
            throw new RuntimeException(sprintf('%s: wrong checksum', $url));
        }

        $directory->writeFile($path, $content);

        return $content;
    }
}
