<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseSealerInterface;
use Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface;
use Ucp\Sdk\Provider\Extension\CheckoutExtensionInterface;
use Ucp\Sdk\Provider\Extension\CheckoutNegotiation;
use Ucp\Sdk\Provider\Extension\PaymentMandateVerifierInterface;
use Ucp\Sdk\Provider\Extension\StoredCheckout;
use Ucp\Sdk\Security\DetachedJwsSigner;
use Ucp\Sdk\Security\JcsCanonicalizer;
use Ucp\Sdk\Security\SdJwtMandateVerifier;

/**
 * AP2 mandates on checkout (`dev.ucp.common.payment.ap2_mandate`). The module declares that id only;
 * the 2026-04-08 pack maps it to `dev.ucp.shopping.ap2_mandate` wherever an id meets the wire, so each
 * profile carries exactly one of the two. The wire shape is the same in both releases.
 *
 * It has no operations of its own. It signs every checkout response (`ap2.merchant_authorization`)
 * as a response sealer, and vets `complete_checkout` as a checkout guard: a checkout mandate must
 * be present, its SD-JWT, key binding and lifetime must verify against the platform's keys, the
 * business's own authorization inside it must verify against the business's keys, and the embedded
 * id, totals and line items must still equal the stored session.
 *
 * The payment mandate (`payment.instruments[*].credential.token`) is never rewritten. Its
 * verification belongs to the payment handler or PSP; configure a `PaymentMandateVerifierInterface`
 * to have the business check it as well.
 *
 * AP2 is opt-in: with `SecurityConfig::$ap2Enabled` off the module neither seals nor guards, and the
 * profile does not advertise the capability.
 */
final class Ap2MandateModule implements CapabilityModuleInterface, CheckoutExtensionInterface, ResponseSealerInterface
{
    /**
     * The UCP spec says to "extract the checkout object from the verified mandate claims" and leaves
     * the claim layout to AP2; the checkout mandate is read from this claim.
     */
    public const CHECKOUT_CLAIM = 'checkout';

    public function __construct(
        private readonly CheckoutAp2KeysInterface $keys,
        private readonly SdJwtMandateVerifier $mandates,
        private readonly DetachedJwsSigner $signer = new DetachedJwsSigner(),
        private readonly ?string $audience = null,
        private readonly ?PaymentMandateVerifierInterface $paymentMandates = null,
        private readonly JcsCanonicalizer $jcs = new JcsCanonicalizer(),
    ) {
    }

    public function capabilities(): array
    {
        return [UcpCapability::PaymentAp2Mandate->value];
    }

    public function operations(): array
    {
        return [];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array
    {
        throw new \LogicException('The AP2 module declares no operations.');
    }

    public function seal(OperationDefinition $operation, array $envelope, RequestContext $context): array
    {
        if ($operation->capability !== UcpCapability::Checkout->value || ! $this->negotiated($context)) {
            return $envelope;
        }

        $authorization = $this->signer->sign(Json::encode($envelope), $this->keys->signingKey($context));
        $ap2 = is_array($envelope['ap2'] ?? null) ? $envelope['ap2'] : [];
        $ap2['merchant_authorization'] = $authorization;
        $envelope['ap2'] = $ap2;

        return $envelope;
    }

    public function guard(object $command, ?StoredCheckout $stored, RequestContext $context): void
    {
        if (! $command instanceof CheckoutCompleteCommand || $stored === null || ! $this->negotiated($context)) {
            return;
        }

        // Read before the mandate is checked, so a completion of an unknown session stays a
        // not-found rather than a mandate refusal.
        $current = $stored->wire();
        $embedded = $this->verifiedCheckout($command, $context);
        $this->assertOwnAuthorization($embedded, $context);
        $this->assertSameTerms($embedded, $current);
        $this->assertPaymentMandates($command, $current, $context);
    }

    private function negotiated(RequestContext $context): bool
    {
        return $context->config->security->ap2Enabled && CheckoutNegotiation::isNegotiated($context, UcpCapability::PaymentAp2Mandate);
    }

    /**
     * @return array<array-key, mixed> the checkout embedded in the verified mandate
     */
    private function verifiedCheckout(CheckoutCompleteCommand $command, RequestContext $context): array
    {
        $mandate = $command->ap2?->checkoutMandate;
        if ($mandate === null || $mandate === '') {
            throw $this->refuse('mandate_required', 'AP2 was negotiated, but the request lacks ap2.checkout_mandate.', MessageSeverity::Recoverable);
        }

        $platformKeys = $this->keys->platformKeys($context);
        if ($platformKeys === []) {
            throw $this->refuse('agent_missing_key', 'The platform profile has no key to verify the checkout mandate with.');
        }

        $result = $this->mandates->verify($mandate, $platformKeys, $this->audience);
        if (! $result->verified) {
            $code = $result->failureCode ?? 'mandate_invalid_signature';

            throw $this->refuse($code, $result->failureReason ?? 'The checkout mandate could not be verified.', $code === 'mandate_expired' ? MessageSeverity::Recoverable : MessageSeverity::Unrecoverable);
        }

        $embedded = $result->claims[self::CHECKOUT_CLAIM] ?? null;
        if (! is_array($embedded)) {
            throw $this->refuse('mandate_scope_mismatch', 'The checkout mandate does not embed a checkout.');
        }

        return $embedded;
    }

    /**
     * @param array<array-key, mixed> $embedded
     */
    private function assertOwnAuthorization(array $embedded, RequestContext $context): void
    {
        $ap2 = $embedded['ap2'] ?? null;
        $jws = is_array($ap2) ? ($ap2['merchant_authorization'] ?? null) : null;
        if (! is_string($jws) || $jws === '') {
            throw $this->refuse('merchant_authorization_missing', 'The checkout in the mandate carries no ap2.merchant_authorization.');
        }

        $result = $this->signer->verify($jws, $embedded, $this->keys->businessKeys($context));
        if (! $result->verified) {
            throw $this->refuse('merchant_authorization_invalid', $result->failureReason ?? 'The business authorization in the mandate does not verify.');
        }
    }

    /**
     * @param array<array-key, mixed> $embedded
     * @param array<array-key, mixed> $current
     */
    private function assertSameTerms(array $embedded, array $current): void
    {
        foreach (['id', 'totals', 'line_items'] as $member) {
            if ($this->jcs->canonicalize($embedded[$member] ?? null) !== $this->jcs->canonicalize($current[$member] ?? null)) {
                throw $this->refuse('mandate_scope_mismatch', sprintf('The checkout in the mandate no longer matches the session: "%s" differs.', $member), MessageSeverity::Unrecoverable, '/' . $member);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $current
     */
    private function assertPaymentMandates(CheckoutCompleteCommand $command, array $current, RequestContext $context): void
    {
        if ($this->paymentMandates === null) {
            return;
        }

        foreach ($command->payment->instruments as $instrument) {
            $token = $instrument->credential['token'] ?? null;
            if (! is_string($token)) {
                continue;
            }

            $result = $this->paymentMandates->verify($token, $current, $context);
            if (! $result->verified) {
                throw $this->refuse($result->failureCode ?? 'mandate_invalid_signature', $result->failureReason ?? 'The payment mandate could not be verified.');
            }
        }
    }

    private function refuse(string $code, string $content, MessageSeverity $severity = MessageSeverity::Unrecoverable, ?string $path = null): BusinessOutcomeException
    {
        return new BusinessOutcomeException($code, $content, $severity, $path);
    }
}
