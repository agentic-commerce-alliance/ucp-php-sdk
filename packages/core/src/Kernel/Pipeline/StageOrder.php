<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

/**
 * The agreed position of every stage, with gaps so a later slice can slot between two of them.
 *
 * Positions reserved for stages other slices add, so nothing here needs to change when they land:
 * agent profile 400, request signature verification 500, response signing 550, operation
 * resolution 580, idempotency 600, capability negotiation 700. Response signing sits outside
 * idempotency on purpose: a replayed response must be signed afresh for this request, not replayed
 * with the original signature. Resolution sits after signature verification, so an unsigned
 * request is refused for its signature before anything reads which operation it names.
 */
final class StageOrder
{
    public const TRANSPORT_AVAILABILITY = 100;
    public const BODY_SIZE = 200;
    public const PROTOCOL_VERSION = 300;
    public const AGENT_PROFILE = 400;
    public const SIGNATURE = 500;
    public const RESPONSE_SIGNING = 550;
    public const RESOLUTION = 580;
    public const IDENTITY = 590;
    public const IDEMPOTENCY = 600;
    public const NEGOTIATION = 700;
    public const DISPATCH = 800;

    private function __construct()
    {
    }
}
