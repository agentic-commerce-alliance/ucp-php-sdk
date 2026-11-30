"""Generates SD-JWT + KB-JWT presentations with the independent `sd-jwt` library (OpenWallet
Foundation, built on `jwcrypto`), so SdJwtMandateVerifierTest checks the PHP verifier against a
presentation it did not produce.

Run:  python3 -I sd_jwt_mandates.py > ../sd-jwt-mandates.json
Needs: pip install sd-jwt jwcrypto   (generated with sd-jwt 0.10.4, jwcrypto 1.6.2)

Keys are generated fresh on every run, so a regenerated fixture differs byte for byte; the public
issuer key and the clock the presentation was minted at are written into the fixture, and the test
reads them from there.
"""

import json
import sys
from unittest import mock

from jwcrypto.jwk import JWK
from sd_jwt.common import SDObj
from sd_jwt.holder import SDJWTHolder
from sd_jwt.issuer import SDJWTIssuer

MINTED_AT = 1_700_000_000
LIFETIME = 3600
AUDIENCE = "https://shop.example"
NONCE = "checkout-nonce-123"

CASES = [
    ("es256", {"kty": "EC", "crv": "P-256"}, "ES256"),
    ("es384", {"kty": "EC", "crv": "P-384"}, "ES384"),
    ("ed25519", {"kty": "OKP", "crv": "Ed25519"}, "EdDSA"),
]


def public(key: JWK, kid: str) -> dict:
    exported = json.loads(key.export_public())
    exported["kid"] = kid
    return exported


def mint(name: str, params: dict, alg: str) -> dict:
    issuer_key = JWK.generate(**params, kid=f"issuer-{name}")
    holder_key = JWK.generate(**params, kid=f"holder-{name}")

    claims = {
        "iss": "https://agent.example",
        "exp": MINTED_AT + LIFETIME,
        "nbf": MINTED_AT - 10,
        SDObj("checkout_hash"): "sha-256:abc123",
        SDObj("max_amount"): {"currency": "EUR", SDObj("value"): 4999},
        "scopes": ["checkout", SDObj("payment")],
    }

    issuer = SDJWTIssuer(
        claims,
        issuer_key,
        holder_key,
        sign_alg=alg,
        add_decoy_claims=True,
        extra_header_parameters={"typ": "dc+sd-jwt"},
    )

    holder = SDJWTHolder(issuer.sd_jwt_issuance)
    with mock.patch("sd_jwt.holder.time", return_value=MINTED_AT):
        holder.create_presentation(
            {"checkout_hash": True, "max_amount": {"value": True}, "scopes": [False, True]},
            nonce=NONCE,
            aud=AUDIENCE,
            holder_key=holder_key,
            sign_alg=alg,
        )

    return {
        "alg": alg,
        "issuer_jwk": public(issuer_key, f"issuer-{name}"),
        "holder_jwk": public(holder_key, f"holder-{name}"),
        "presentation": holder.sd_jwt_presentation,
        "disclosed": {
            "checkout_hash": "sha-256:abc123",
            "max_amount": {"currency": "EUR", "value": 4999},
            "scopes": ["checkout", "payment"],
        },
    }


json.dump(
    {
        "generator": "sd-jwt (openwallet-foundation-labs/sd-jwt-python) 0.10.4 + jwcrypto 1.6.2",
        "minted_at": MINTED_AT,
        "exp": MINTED_AT + LIFETIME,
        "nbf": MINTED_AT - 10,
        "audience": AUDIENCE,
        "nonce": NONCE,
        "cases": {name: mint(name, params, alg) for name, params, alg in CASES},
    },
    sys.stdout,
    indent=2,
)
sys.stdout.write("\n")
