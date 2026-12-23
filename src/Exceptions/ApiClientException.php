<?php

declare(strict_types=1);

namespace SharpAPI\Core\Exceptions;

use GuzzleHttp\Exception\ClientException;

/**
 * A 4xx answer from SharpAPI (other than 429, which the client retries).
 *
 * It extends Guzzle's ClientException, so existing `catch (ClientException $e)` and
 * `catch (GuzzleException $e)` blocks keep catching it. The message is the API's own
 * message, and the fields of the error body are available through the getters, for
 * example the numbers of a 402 answered with `reason: insufficient_quota`.
 *
 * @api
 */
class ApiClientException extends ClientException
{
    /** @var array<string, mixed> */
    private array $responseData = [];

    public static function fromClientException(ClientException $exception): self
    {
        $data = json_decode((string) $exception->getResponse()->getBody(), true);
        $data = is_array($data) ? $data : [];

        $message = is_string($data['message'] ?? null) && $data['message'] !== ''
            ? $data['message']
            : $exception->getMessage();

        $apiException = new self($message, $exception->getRequest(), $exception->getResponse(), $exception);
        $apiException->responseData = $data;

        return $apiException;
    }

    /**
     * @api
     */
    public function getStatusCode(): int
    {
        return $this->getResponse()->getStatusCode();
    }

    /**
     * The decoded JSON error body, or an empty array when the body was not JSON.
     *
     * @return array<string, mixed>
     *
     * @api
     */
    public function getResponseData(): array
    {
        return $this->responseData;
    }

    /**
     * Why the request was refused, e.g. `insufficient_quota` on a 402.
     *
     * @api
     */
    public function getReason(): ?string
    {
        return is_string($this->responseData['reason'] ?? null) ? $this->responseData['reason'] : null;
    }

    /**
     * On a 402 with `reason: insufficient_quota`: the words the job would need.
     *
     * @api
     */
    public function getEstimatedWords(): ?int
    {
        return is_numeric($this->responseData['estimated_words'] ?? null) ? (int) $this->responseData['estimated_words'] : null;
    }

    /**
     * On a 402 with `reason: insufficient_quota`: the words left in the monthly quota.
     *
     * @api
     */
    public function getRemainingWords(): ?int
    {
        return is_numeric($this->responseData['remaining_words'] ?? null) ? (int) $this->responseData['remaining_words'] : null;
    }

    /**
     * Validation errors of a 422, by field.
     *
     * @return array<string, list<string>>
     *
     * @api
     */
    public function getErrors(): array
    {
        return is_array($this->responseData['errors'] ?? null) ? $this->responseData['errors'] : [];
    }
}
