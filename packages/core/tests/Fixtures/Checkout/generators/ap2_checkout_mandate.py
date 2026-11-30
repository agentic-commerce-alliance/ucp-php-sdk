"""Generates the AP2 checkout fixtures for Ap2MandateModuleTest with independent libraries.

The checkout mandate is an SD-JWT + KB-JWT minted by `sd-jwt` / `jwcrypto`; the business
authorization inside it (`ap2.merchant_authorization`) is a detached JWS made with `cryptography`
over the checkout without its `ap2` member, in RFC 8785 form. Ed25519 signatures are deterministic,
so the business key is Ed25519 and the fixture also carries the exact JWS a conformant signer must
produce for a response body, with its private key, to compare the SDK's signer against byte for byte.

Run:  python3 -I ap2_checkout_mandate.py > ../ap2-checkout-mandate.json
Needs: pip install sd-jwt jwcrypto cryptography
"""

import base64
import json
import sys
from unittest import mock

from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric import ed25519
from jwcrypto.jwk import JWK
from sd_jwt.common import SDObj
from sd_jwt.holder import SDJWTHolder
from sd_jwt.issuer import SDJWTIssuer

MINTED_AT = 1_700_000_000
LIFETIME = 3600


def b64u(raw: bytes) -> str:
    return base64.urlsafe_b64encode(raw).rstrip(b"=").decode()


def jcs(value) -> bytes:
    return json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode()


def business_key(kid: str):
    key = ed25519.Ed25519PrivateKey.generate()
    pub = key.public_key().public_bytes(serialization.Encoding.Raw, serialization.PublicFormat.Raw)
    return {
        "kid": kid,
        "private": key,
        "jwk": {"kty": "OKP", "crv": "Ed25519", "x": b64u(pub), "kid": kid},
        "private_pem": key.private_bytes(serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()).decode(),
        "public_pem": key.public_key().public_bytes(serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo).decode(),
    }


def authorize(checkout: dict, key) -> str:
    unsigned = {k: v for k, v in checkout.items() if k != "ap2"}
    header = b64u(json.dumps({"alg": "EdDSA", "kid": key["kid"]}, separators=(",", ":")).encode())
    signing_input = (header + "." + b64u(jcs(unsigned))).encode()
    return header + ".." + b64u(key["private"].sign(signing_input))


def checkout(total: int, **extra) -> dict:
    body = {
        "id": "chk_ap2",
        "status": "ready_for_complete",
        "currency": "EUR",
        "line_items": [{"id": "li_1", "item": {"id": "sku-1", "title": "Shoe", "price": 1250}, "quantity": 2, "totals": [{"type": "subtotal", "amount": 2500}]}],
        "totals": [{"type": "subtotal", "amount": 2500}, {"type": "total", "amount": total}],
        "links": [{"type": "terms_of_service", "url": "https://shop.example/tos"}],
    }
    body.update(extra)
    return body


def signed(total: int, key) -> dict:
    body = checkout(total)
    body["ap2"] = {"merchant_authorization": authorize(body, key)}
    return body


def mint(embedded: dict, issuer_key: JWK, holder_key: JWK, minted_at: int = MINTED_AT) -> str:
    claims = {"iss": "https://agent.example", "exp": minted_at + LIFETIME, "nbf": minted_at - 10, SDObj("checkout"): embedded}
    issuer = SDJWTIssuer(claims, issuer_key, holder_key, sign_alg="ES256", add_decoy_claims=False, extra_header_parameters={"typ": "dc+sd-jwt"})
    holder = SDJWTHolder(issuer.sd_jwt_issuance)
    with mock.patch("sd_jwt.holder.time", return_value=minted_at):
        holder.create_presentation({"checkout": True}, nonce="n", aud="https://shop.example", holder_key=holder_key, sign_alg="ES256")
    return holder.sd_jwt_presentation


def public(key: JWK, kid: str) -> dict:
    exported = json.loads(key.export_public())
    exported["kid"] = kid
    return exported


business = business_key("business-1")
stranger = business_key("business-1")  # same kid, different key: a forged authorization
platform = JWK.generate(kty="EC", crv="P-256", kid="platform-1")
holder = JWK.generate(kty="EC", crv="P-256", kid="holder-1")
other_platform = JWK.generate(kty="EC", crv="P-256", kid="platform-1")

session = checkout(2500)
unsigned_embedded = checkout(2500)
forged_embedded = checkout(2500)
forged_embedded["ap2"] = {"merchant_authorization": authorize(forged_embedded, stranger)}
tampered_embedded = signed(2500, business)
tampered_embedded["totals"][1]["amount"] = 1  # changed after the business signed it

response_body = {
    "ucp": {"version": "2026-08-25", "capabilities": {"dev.ucp.shopping.checkout": [{"version": "2026-08-25"}]}, "payment_handlers": {}},
    "id": "chk_1",
    "status": "incomplete",
    "currency": "EUR",
    "totals": [{"type": "total", "amount": 2500}],
    "links": [],
    "line_items": [],
}

json.dump(
    {
        "generator": "sd-jwt + jwcrypto (mandate), cryptography (business authorization)",
        "minted_at": MINTED_AT,
        "exp": MINTED_AT + LIFETIME,
        "audience": "https://shop.example",
        "session": session,
        "business_jwk": business["jwk"],
        "business_private_pem": business["private_pem"],
        "business_public_pem": business["public_pem"],
        "platform_jwk": public(platform, "platform-1"),
        "other_platform_jwk": public(other_platform, "platform-1"),
        "mandates": {
            "valid": mint(signed(2500, business), platform, holder),
            "stale_totals": mint(signed(3000, business), platform, holder),
            "unsigned_checkout": mint(unsigned_embedded, platform, holder),
            "forged_authorization": mint(forged_embedded, platform, holder),
            "tampered_after_signing": mint(tampered_embedded, platform, holder),
        },
        "sealed_response": {"body": response_body, "jws": authorize(response_body, business)},
    },
    sys.stdout,
    indent=2,
)
sys.stdout.write("\n")
