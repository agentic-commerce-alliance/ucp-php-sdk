"""Generates detached-JWS fixtures with the Python `cryptography` package.

The payload is the checkout without its `ap2` member, in RFC 8785 form (ASCII-only keys and values
here, so sorted keys and compact separators are identical to JCS). The signature is fixed-width
r||s as RFC 7518 3.4 requires.

    python3 -I detached_jws.py > ../detached-jws.json
"""
import base64
import json

from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec, ed25519
from cryptography.hazmat.primitives.asymmetric.utils import decode_dss_signature


def b64u(raw: bytes) -> str:
    return base64.urlsafe_b64encode(raw).rstrip(b"=").decode()


def jwk_ec(pub, crv, size):
    n = pub.public_numbers()
    return {"kty": "EC", "crv": crv, "x": b64u(n.x.to_bytes(size, "big")), "y": b64u(n.y.to_bytes(size, "big"))}


checkout = {
    "id": "chk_1",
    "currency": "EUR",
    "line_items": [{"id": "li_1", "quantity": 2, "item": {"id": "sku-1", "price": 1250}}],
    "totals": [{"type": "total", "amount": 2500}],
    "ap2": {"merchant_authorization": "ignored"},
}
payload = {k: v for k, v in checkout.items() if k != "ap2"}
payload_bytes = json.dumps(payload, sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode()

out = {"checkout": checkout, "payload_b64u": b64u(payload_bytes), "cases": {}}
for name, alg, crv, size, key, digest in [
    ("es256", "ES256", "P-256", 32, ec.generate_private_key(ec.SECP256R1()), hashes.SHA256()),
    ("es384", "ES384", "P-384", 48, ec.generate_private_key(ec.SECP384R1()), hashes.SHA384()),
    ("ed25519", "EdDSA", None, None, ed25519.Ed25519PrivateKey.generate(), None),
]:
    header = b64u(json.dumps({"alg": alg, "kid": "k-" + name}, separators=(",", ":")).encode())
    signing_input = (header + "." + b64u(payload_bytes)).encode()
    if name == "ed25519":
        sig = key.sign(signing_input)
        raw = key.public_key().public_bytes(serialization.Encoding.Raw, serialization.PublicFormat.Raw)
        jwk = {"kty": "OKP", "crv": "Ed25519", "x": b64u(raw)}
    else:
        r, s = decode_dss_signature(key.sign(signing_input, ec.ECDSA(digest)))
        sig = r.to_bytes(size, "big") + s.to_bytes(size, "big")
        jwk = jwk_ec(key.public_key(), crv, size)
    jwk["kid"] = "k-" + name
    out["cases"][name] = {"jws": header + ".." + b64u(sig), "jwk": jwk}

print(json.dumps(out, indent=2))
