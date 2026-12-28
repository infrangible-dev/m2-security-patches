<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Exception;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use RuntimeException;

/**
 * Requests to the servers with the security information.
 */
class HttpClient
{
    /** GitHub requires a name. It is the same for all shops and says nothing about the shop. */
    public const USER_AGENT = 'Infrangible-SecurityPatches';

    /** The seconds until a request is given up. */
    public const TIMEOUT = 20;

    /**
     * @param CurlFactory $curlFactory
     * @param Json $json
     */
    public function __construct(protected CurlFactory $curlFactory, protected Json $json)
    {
    }

    /**
     * Returns the content of an address.
     *
     * @param string $url
     * @param array|null $data the values of a form to send, null for a simple request
     *
     * @phpstan-param array<string, list<string>>|null $data
     *
     * @return string
     * @throws RuntimeException
     */
    public function request(string $url, ?array $data = null): string
    {
        $curl = $this->curlFactory->create();

        $curl->setTimeout(self::TIMEOUT);
        $curl->addHeader('User-Agent', self::USER_AGENT);

        try {
            if ($data === null) {
                $curl->get($url);
            } else {
                $curl->post($url, $data);
            }
        } catch (Exception $exception) {
            throw new RuntimeException(sprintf('%s: %s', $url, $exception->getMessage()), 0, $exception);
        }

        if ($curl->getStatus() !== 200) {
            throw new RuntimeException(sprintf('%s: HTTP %d', $url, $curl->getStatus()));
        }

        return $curl->getBody();
    }

    /**
     * Returns the data of an address with JSON.
     *
     * @param string $url
     * @param array|null $data the values of a form to send, null for a simple request
     *
     * @phpstan-param array<string, list<string>>|null $data
     *
     * @return array
     * @phpstan-return array<int|string, mixed>
     * @throws RuntimeException
     */
    public function requestJson(string $url, ?array $data = null): array
    {
        try {
            $result = $this->json->unserialize($this->request($url, $data));
        } catch (\InvalidArgumentException $exception) {
            throw new RuntimeException(sprintf('%s: %s', $url, $exception->getMessage()), 0, $exception);
        }

        if (! is_array($result)) {
            throw new RuntimeException(sprintf('%s: no data', $url));
        }

        return $result;
    }
}
