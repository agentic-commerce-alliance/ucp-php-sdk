"""Generates Fixtures/Security/ecdsa-raw-signatures.json with Python `cryptography`.

The point of the fixture is that an independent ECDSA implementation produced every signature
and encoded it as the fixed-width r||s form RFC 9421 section 3.3.1 requires. Cases are picked
for the edges a DER <-> raw converter gets wrong: an `r` or `s` with its top bit set (DER adds
a leading zero byte) and an `r` or `s` with a leading zero byte (DER drops it).

Run:  python3 -I ecdsa_raw_signatures.py > ../ecdsa-raw-signatures.json
Needs: pip install cryptography
"""
import base64
import json

from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.hazmat.primitives.asymmetric.utils import decode_dss_signature, encode_dss_signature

CURVES = {
    "P-256": (ec.SECP256R1(), hashes.SHA256(), 32, "ES256"),
    "P-384": (ec.SECP384R1(), hashes.SHA384(), 48, "ES384"),
}


def b64(data: bytes) -> str:
    return base64.b64encode(data).decode()


def b64u(data: bytes) -> str:
    return base64.urlsafe_b64encode(data).rstrip(b"=").decode()


def classify(r: int, s: int, size: int) -> set:
    tags = set()
    top = 1 << (size * 8 - 1)
    short = 1 << ((size - 1) * 8)
    if r & top:
        tags.add("r-high-bit")
    if s & top:
        tags.add("s-high-bit")
    if r < short:
        tags.add("r-short")
    if s < short:
        tags.add("s-short")
    return tags


def main() -> None:
    out = {"generator": "ecdsa_raw_signatures.py (python cryptography)", "curves": {}}
    for name, (curve, digest, size, alg) in CURVES.items():
        key = ec.generate_private_key(curve)
        numbers = key.public_key().public_numbers()
        pem = key.public_key().public_bytes(
            serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo
        ).decode()
        wanted = {"r-short", "s-short", "r-high-bit", "s-high-bit", "plain"}
        cases = []
        counter = 0
        while wanted:
            counter += 1
            message = f"{name} fixture message {counter}".encode()
            der = key.sign(message, ec.ECDSA(digest))
            r, s = decode_dss_signature(der)
            tags = classify(r, s, size)
            if not tags:
                tags = {"plain"}
            for tag in sorted(tags & wanted):
                wanted.discard(tag)
                raw = r.to_bytes(size, "big") + s.to_bytes(size, "big")
                assert encode_dss_signature(r, s) == der
                cases.append({
                    "case": tag,
                    "message_b64": b64(message),
                    "signature_raw_b64": b64(raw),
                    "signature_der_b64": b64(der),
                })
        out["curves"][name] = {
            "alg": alg,
            "jwk": {"kty": "EC", "crv": name, "x": b64u(numbers.x.to_bytes(size, "big")), "y": b64u(numbers.y.to_bytes(size, "big"))},
            "public_key_pem": pem,
            "cases": cases,
        }
    print(json.dumps(out, indent=2))


main()
