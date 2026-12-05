#!/usr/bin/env python3
"""Lightweight HTTP inbox capturing live signed UCP webhooks for black-box verification."""

from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import threading

RECEIVED = []
LOCK = threading.Lock()


class WebhookInboxHandler(BaseHTTPRequestHandler):
    def do_GET(self) -> None:
        if self.path == "/health":
            self._send_json(200, {"status": "ok"})
            return

        if self.path == "/webhooks/received":
            with LOCK:
                snapshot = list(RECEIVED)
            self._send_json(200, {"count": len(snapshot), "webhooks": snapshot})
            return

        self._send_json(404, {"error": "not_found"})

    def do_POST(self) -> None:
        if self.path == "/webhooks/reset":
            with LOCK:
                RECEIVED.clear()
            self._send_json(200, {"reset": True})
            return

        length = int(self.headers.get("Content-Length", "0"))
        body = self.rfile.read(length).decode("utf-8", errors="replace")
        headers = {k.lower(): v for k, v in self.headers.items()}

        entry = {
            "path": self.path,
            "headers": headers,
            "body": body,
            "webhook_id": headers.get("webhook-id"),
        }

        with LOCK:
            RECEIVED.append(entry)

        self._send_json(200, {"accepted": True, "webhook_id": entry["webhook_id"]})

    def log_message(self, format: str, *args: object) -> None:
        return

    def _send_json(self, status: int, payload: object) -> None:
        raw = json.dumps(payload).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)


if __name__ == "__main__":
    HTTPServer(("0.0.0.0", 8089), WebhookInboxHandler).serve_forever()
