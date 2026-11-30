<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Refuses an oversized body before anything parses, hashes or verifies it. A declared
 * `Content-Length` over the limit is refused without reading the body at all.
 */
final class BodySizeLimitStage implements PipelineStageInterface
{
    public function order(): int
    {
        return StageOrder::BODY_SIZE;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $limit = $context->config->security->maxRequestBodyBytes;
        $declared = $context->header('Content-Length');

        if (($declared !== null && preg_match('/^[0-9]+$/D', $declared) === 1 && (int) $declared > $limit) || strlen($context->request->body) > $limit) {
            throw new UcpProtocolException(ProtocolErrorCode::PayloadTooLarge, sprintf('The request body exceeds the limit of %d bytes.', $limit));
        }

        return $next($context);
    }
}
