#!/usr/bin/env python3
"""Independent RFC 9421 verifier for a UCP order webhook.

It shares no code with the SDK. It rebuilds the signature base from the *covered list the sender
declared*, as RFC 9421 section 2.5 requires, checks that list against the normative minimum from the
UCP spec (docs/specification/signatures.md, REST request signing), and verifies the ECDSA P-256
signature as fixed-width r||s (RFC 9421 section 3.3.4), never DER.

Usage: verify_webhook_rfc9421.py <export.json>
Exit status 0 when every check passes.
"""

import base64
import hashlib
import json
import re
import sys
from urllib.parse import urlsplit

from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.hazmat.primitives.asymmetric.utils import encode_dss_signature

# Normative minimum for a UCP signed request: UCP-Agent MUST be present and signed with the body.
REQUIRED = ['"@method"', '"@authority"', '"@path"', '"ucp-agent"', '"content-digest"', '"content-type"']

failures = []


def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + (' -- ' + detail if detail and not ok else ''))
    if not ok:
        failures.append(name)


def header(headers, name):
    for key, value in headers.items():
        if key.lower() == name:
            return value
    raise KeyError(name)


def parse_signature_input(value):
    m = re.fullmatch(r'(?P<label>[a-z0-9]+)=\((?P<covered>[^)]*)\)(?P<params>.*)', value)
    if not m:
        raise ValueError('unparseable Signature-Input: ' + value)
    covered = re.findall(r'"[^"]+"', m.group('covered'))
    params = {}
    for part in m.group('params').split(';')[1:]:
        k, _, v = part.partition('=')
        params[k] = v.strip('"')
    return m.group('label'), covered, m.group('covered'), m.group('params'), params


def component_value(identifier, req):
    name = identifier.strip('"')
    parts = urlsplit(req['url'])
    if name == '@method':
        return req['method'].upper()
    if name == '@authority':
        return parts.netloc.lower()
    if name == '@path':
        return parts.path or '/'
    if name == '@query':
        return '?' + parts.query
    return header(req['headers'], name).strip()


def main(path):
    req = json.load(open(path))
    headers = req['headers']
    body = req['body'].encode()

    label, covered, covered_raw, params_raw, params = parse_signature_input(header(headers, 'signature-input'))
    print('signature label   :', label)
    print('covered components:', ' '.join(covered))
    print('parameters        :', params_raw)

    check('no alg parameter (signatures.md: the algorithm is taken from the key, not the signature)', 'alg' not in params)
    check('created is present and numeric', params.get('created', '').isdigit())
    check('keyid names the published key', params.get('keyid') == req['kid'])
    check('covered list contains every normative component', all(c in covered for c in REQUIRED),
          'missing ' + ', '.join(c for c in REQUIRED if c not in covered))
    check('every covered header component is actually present on the request',
          all(c.startswith('"@') or c.strip('"') in {k.lower() for k in headers} for c in covered))
    check('@query is covered iff the URL has a query', ('"@query"' in covered) == bool(urlsplit(req['url']).query))

    digest = header(headers, 'content-digest')
    expected = 'sha-256=:' + base64.b64encode(hashlib.sha256(body).digest()).decode() + ':'
    check('Content-Digest equals SHA-256 of the exact body bytes (RFC 9530)', digest == expected)
    check('Webhook-Id is a UUID', re.fullmatch(r'[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}', header(headers, 'webhook-id')) is not None)
    check('UCP-Agent carries a profile URL', header(headers, 'ucp-agent').startswith('profile="https://'))

    lines = ['%s: %s' % (c, component_value(c, req)) for c in covered]
    lines.append('"@signature-params": (%s)%s' % (covered_raw, params_raw))
    base = '\n'.join(lines).encode()

    sig_header = header(headers, 'signature')
    m = re.fullmatch(re.escape(label) + r'=:([A-Za-z0-9+/=]+):', sig_header)
    check('Signature header is a well-formed byte sequence for the same label', m is not None)
    raw = base64.b64decode(m.group(1))
    check('signature is fixed-width r||s (64 bytes for P-256), not DER', len(raw) == 64, 'length %d' % len(raw))

    key = serialization.load_pem_public_key(req['public_key_pem'].encode())
    r, s = int.from_bytes(raw[:32], 'big'), int.from_bytes(raw[32:], 'big')
    try:
        key.verify(encode_dss_signature(r, s), base, ec.ECDSA(hashes.SHA256()))
        verified = True
    except InvalidSignature:
        verified = False
    check('ECDSA P-256 / SHA-256 signature verifies over the independently rebuilt base', verified)

    tampered = base.replace(b'"@path":', b'"@path": /x', 1)
    try:
        key.verify(encode_dss_signature(r, s), tampered, ec.ECDSA(hashes.SHA256()))
        negative = False
    except InvalidSignature:
        negative = True
    check('negative control: a modified base is rejected', negative)

    print('\nRESULT:', 'FAILED (%d)' % len(failures) if failures else 'ALL CHECKS PASSED')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1]))
