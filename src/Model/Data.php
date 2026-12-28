<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use FeWeDev\Base\Variables;

/**
 * Reads values of data from other servers and of saved data, whose structure is not certain.
 */
class Data
{
    /**
     * @param Variables $variables
     */
    public function __construct(protected Variables $variables)
    {
    }

    /**
     * Returns a text, an empty one if the value is missing.
     *
     * @param mixed $data
     * @param string $key
     *
     * @return string
     */
    public function getString(mixed $data, string $key): string
    {
        $value = is_array($data) ? $data[ $key ] ?? null : null;

        return is_scalar($value) ? $this->variables->stringValueOrDefault($value) : '';
    }

    /**
     * Returns a list of texts.
     *
     * @param mixed $data
     * @param string $key
     *
     * @return array
     * @phpstan-return list<string>
     */
    public function getStrings(mixed $data, string $key): array
    {
        return array_values(array_filter($this->getArray($data, $key), 'is_string'));
    }

    /**
     * Returns a list or named values, empty if the value is missing.
     *
     * @param mixed $data
     * @param string $key
     *
     * @return array
     * @phpstan-return array<int|string, mixed>
     */
    public function getArray(mixed $data, string $key): array
    {
        $value = is_array($data) ? $data[ $key ] ?? null : null;

        return is_array($value) ? $value : [];
    }

    /**
     * Returns a web address, an empty text for anything else.
     *
     * @param mixed $data
     * @param string $key
     *
     * @return string
     */
    public function getLink(mixed $data, string $key): string
    {
        $link = $this->getString($data, $key);

        return str_starts_with($link, 'https://') ? $link : '';
    }
}
