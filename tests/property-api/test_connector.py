"""No network or live credentials. Exercise the actual MCP and OAuth boundary."""

import asyncio
import importlib.util
import io
import os
import time
import unittest
from pathlib import Path
from unittest.mock import patch

import jwt
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from fastmcp import Client
from PIL import Image
from starlette.testclient import TestClient

root = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location(
    "connector", root / "tools/property-mcp/server.py"
)
connector = importlib.util.module_from_spec(spec)
with patch.dict(
    os.environ,
    {
        "MCP_BASE": "https://mcp.example.test",
        "OAUTH_ISSUER": "https://issuer.example.test",
        "OAUTH_SUBJECT": "owner",
        "OAUTH_JWKS": "https://issuer.example.test/keys",
        "DRIVE_ROOT": "root",
        "PROPERTY_TOKEN": "a" * 64,
    },
):
    spec.loader.exec_module(connector)


class ConnectorTests(unittest.TestCase):
    def test_routes(self):
        async def run():
            async with Client(connector.mcp) as client:
                tools = await client.list_tools()
                self.assertEqual(19, len(tools))
                with patch.object(
                    connector, "wp", return_value={"success": True}
                ) as wp:
                    await client.call_tool("getProperty", {"target": "21"})
                    wp.assert_called_once_with("get", "/properties/21", params={})
                    with self.assertRaises(connector.ToolError):
                        await client.call_tool("getProperty", {"target": "../users"})
                    self.assertEqual(1, wp.call_count)

        asyncio.run(run())

    def test_oauth(self):
        key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        public = (
            key.public_key()
            .public_bytes(
                serialization.Encoding.PEM,
                serialization.PublicFormat.SubjectPublicKeyInfo,
            )
            .decode()
        )
        verifier = connector.OwnerVerifier(
            public_key=public,
            issuer=connector.ISSUER,
            audience=connector.BASE + "/mcp",
            algorithm="RS256",
            required_scopes=["property"],
        )
        claims = {
            "iss": connector.ISSUER,
            "aud": connector.BASE + "/mcp",
            "sub": "owner",
            "scope": "property",
            "exp": int(time.time()) + 60,
        }
        for override in [
            {},
            {"aud": "elsewhere"},
            {"exp": 1},
            {"scope": "other"},
            {"sub": "unknown"},
            {"iss": "elsewhere"},
        ]:
            token = jwt.encode(claims | override, key, algorithm="RS256")
            self.assertEqual(
                bool(asyncio.run(verifier.verify_token(token))), not override
            )
        with TestClient(
            connector.mcp.http_app(path="/mcp", stateless_http=True),
            base_url=connector.BASE,
        ) as client:
            response = client.post("/mcp", json={})
            self.assertEqual(response.status_code, 401)
            self.assertIn("resource_metadata", response.headers["www-authenticate"])
            metadata = client.get("/.well-known/oauth-protected-resource/mcp")
            self.assertEqual(metadata.json()["resource"], connector.BASE + "/mcp")

    def test_media(self):
        buf = io.BytesIO()
        Image.new("RGB", (16, 16)).save(buf, "JPEG")
        meta = {
            "id": "file",
            "name": "private.jpg",
            "mimeType": "image/jpeg",
            "parents": ["root"],
            "version": "1",
        }
        with (
            patch.object(connector.Drive, "__init__", return_value=None),
            patch.object(
                connector.Drive,
                "get",
                side_effect=[meta, meta, buf.getvalue(), meta, meta],
            ),
            patch.object(connector, "wp", return_value={}) as wp,
        ):
            connector.uploadMedia.fn(
                "a" * 64,
                "file",
                "plan",
                "garden-plan.jpg",
                "Plan",
                "Plan",
                "floor_plans",
                offer=0,
            )
            sent = wp.call_args.kwargs
            self.assertEqual(sent["data"]["offer"], 0)
            self.assertEqual(
                Image.open(io.BytesIO(sent["files"]["file"][1])).format, "JPEG"
            )
        with (
            patch.object(connector.Drive, "__init__", return_value=None),
            patch.object(
                connector.Drive,
                "get",
                return_value={"parents": [], "mimeType": "image/jpeg"},
            ),
            self.assertRaises(connector.ToolError),
        ):
            connector.Drive().inside("outside")


if __name__ == "__main__":
    unittest.main()
