<?php

/**
 * The Base model class for request and response models.
 *
 * @author    Payrexx Development <info@payrexx.com>
 * @copyright Payrexx AG
 * @since     v1.0
 */

namespace Payrexx\Models;

use Payrexx\PayrexxException;

/**
 * Class Base
 *
 * @package Payrexx\Models
 */
abstract class Base
{
    protected string $uuid;
    protected int|string $id;

    /**
     * Converts array to response model
     */
    public function fromArray(array $data): static
    {
        foreach ($data as $param => $value) {
            $method = 'set' . str_replace(' ', '', ucwords(str_replace('_', ' ', $param)));
            if (!method_exists($this, $method)) {
                continue;
            }
            $this->$method($value);
        }

        return $this;
    }

    /**
     * Convert object to an associative array
     */
    public function toArray(): array
    {
        $vars = get_object_vars($this);


        return $vars + ['model' => $this->getPath()];
    }

    public function getPath(): string
    {
        $className = explode('\\', get_called_class());
        return end($className);
    }

    /**
     * Encodes only the characters that are not allowed in a URL path segment (RFC 3986).
     * The API needs the others as they are, e.g. the colon in "uuid:...". Encoded values stay unchanged.
     *
     * @throws PayrexxException if the value is a dot segment, cURL would remove it from the path
     */
    public static function encodePathSegment(string $value): string
    {
        if (in_array(rawurldecode($value), ['.', '..'], true)) {
            throw new PayrexxException('Invalid ID or serial number: ' . $value);
        }

        return preg_replace_callback(
            '/%(?![0-9A-Fa-f]{2})|[^A-Za-z0-9\-._~!$&\'()*+,;=:@%]/',
            static fn (array $match): string => rawurlencode($match[0]),
            $value
        );
    }

    /**
     * Returns the corresponding response model object
     */
    public abstract function getResponseModel(): object;

    public function getId(): int|string
    {
        return $this->id;
    }

    public function setId(int|string $id): void
    {
        $this->id = $id;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function setUuid(string $uuid): void
    {
        $this->uuid = $uuid;
    }
}
