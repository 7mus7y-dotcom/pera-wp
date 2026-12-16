"""Restricted binary upload MCP server. Run behind authenticated HTTPS only."""
import os, re, base64, hashlib
import httpx
from mcp.server.fastmcp import FastMCP

REPO = "7mus7y-dotcom/pera-wp"
MAX_BYTES = 8 * 1024 * 1024
mcp = FastMCP("Pera binary media uploader", host="127.0.0.1", port=8765)

@mcp.tool()
def upload_binary_file(branch: str, filename: str, content_base64: str, sha256: str) -> dict:
    """Upload a new binary file to an existing media/<job> branch. Requires actual base64 bytes and SHA256; never accepts a local path or URL."""
    if not re.fullmatch(r"media/[a-z0-9][a-z0-9-]{0,79}", branch):
        raise ValueError("Only media/<job> branches allowed")
    if not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9_.-]{0,119}\.(jpg|jpeg|png|webp|pdf|zip)", filename, re.I):
        raise ValueError("Unsupported filename")
    if len(content_base64) > 4*((MAX_BYTES+2)//3):
        raise ValueError("File too large")
    data = base64.b64decode(content_base64, validate=True)
    digest = hashlib.sha256(data).hexdigest()
    if not data or len(data)>MAX_BYTES or digest != sha256.lower():
        raise ValueError("Invalid size or SHA256 mismatch")
    ext=filename.rsplit(".",1)[1].lower()
    valid = {"jpg":data.startswith(b"\xff\xd8\xff"),"jpeg":data.startswith(b"\xff\xd8\xff"),"png":data.startswith(b"\x89PNG\r\n\x1a\n"),"webp":data[:4]==b"RIFF" and data[8:12]==b"WEBP","pdf":data.startswith(b"%PDF-"),"zip":data.startswith(b"PK\x03\x04")}
    if not valid[ext]:
        raise ValueError("File signature mismatch")
    path="temporary-media/"+filename
    with httpx.Client(base_url="https://api.github.com", headers={"Authorization":"Bearer "+os.environ["PERA_GITHUB_TOKEN"],"Accept":"application/vnd.github+json","X-GitHub-Api-Version":"2022-11-28"}, timeout=60) as client:
        r=client.put(f"/repos/{REPO}/contents/{path}",json={"message":"Upload temporary media "+filename,"content":content_base64,"branch":branch})
        if r.status_code != 201:
            raise RuntimeError(f"GitHub upload failed: HTTP {r.status_code}; no overwrite attempted")
        result=r.json()
    return {"branch":branch,"path":path,"commit_sha":result["commit"]["sha"],"blob_sha":result["content"]["sha"],"sha256":digest,"bytes":len(data)}

if __name__ == "__main__":
    mcp.run(transport="streamable-http")
