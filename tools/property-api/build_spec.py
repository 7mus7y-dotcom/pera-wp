"""Regenerate the REST contract from the reviewed ACF inventory."""

import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2] / "wp-content/plugins/pera-property-api"
fields = json.loads((ROOT / "fields.json").read_text())
string = {"type": "string"}
integer = {"type": "integer", "minimum": 1}
boolean = {"type": "boolean"}
media = {
    "oneOf": [
        {"type": "integer", "minimum": 0},
        {"type": "string", "pattern": "^@[a-z][a-z0-9_-]{0,47}$"},
    ]
}
numeric = {
    "oneOf": [
        {"type": "number", "exclusiveMinimum": 0},
        {"type": "string", "pattern": r"^(?:[0-9]+(?:\.[0-9]+)?)?$"},
    ]
}
token = {"type": "string", "pattern": "^[0-9a-f]{64}$"}


def obj(props, *required):
    return {
        "type": "object",
        "properties": props,
        "additionalProperties": False,
        **({"required": list(required)} if required else {}),
    }


def array(items):
    return {"type": "array", "items": items}


def ref(name):
    return {"$ref": "#/components/schemas/" + name}


location = obj(
    {
        **dict.fromkeys(
            [
                "address",
                "place_id",
                "name",
                "city",
                "state",
                "country",
                "country_short",
                "state_short",
                "post_code",
                "street_name",
                "street_number",
                "street_name_short",
            ],
            string,
        ),
        "lat": {"type": "number", "minimum": -90, "maximum": 90},
        "lng": {"type": "number", "minimum": -180, "maximum": 180},
        "zoom": {"type": "integer", "minimum": 0, "maximum": 22},
    },
    "lat",
    "lng",
)
unit = obj(
    {k: numeric for k in fields if k.startswith("v2_") and fields[k][1] == "number"},
    "v2_bedrooms",
    "v2_gross_size_min",
    "v2_price_usd_min",
)
offer = obj(
    dict.fromkeys(["type", "floor", "notes", "video_text"], string)
    | dict.fromkeys(["net_sqm", "gross_sqm", "cash_price", "list_price"], numeric)
    | {
        "floor_plan_id": media,
        "video_id": {"type": "integer", "minimum": 0},
        "show_in_gallery": boolean,
    }
)
types = {
    "number": numeric,
    "repeater": array(ref("Unit")),
    "checkbox": array(string),
    "google_map": {"oneOf": [location, {"const": ""}]},
    "gallery": array(media),
    "image": media,
    "file": {"type": "integer", "minimum": 0},
    "true_false": boolean,
    "relationship": array(integer),
}
props = {
    k: types.get(t, string)
    for k, (key, t) in fields.items()
    if k not in unit["properties"]
    and k not in ("property_developer_profile", "v2_index_key")
}
props.update(dict.fromkeys(["title", "slug", "excerpt", "content"], string))
props.update(
    dict.fromkeys(
        ["special", "district", "property_type", "region", "property_tags"],
        array({"oneOf": [integer, string]}),
    )
)
props.update(
    featured_image=media,
    offers={
        "type": "object",
        "patternProperties": {"^[0-9]{1,2}$": ref("Offer")},
        "additionalProperties": False,
        "description": "Row index to patch. Append at current length.",
    },
)
change = {
    "property": ref("Property"),
    "version": token,
    "confirmation": token,
    "confirmed_property_id": integer,
}
file_fields = dict.fromkeys(
    ["reference", "filename", "title", "alt", "caption", "description"], string
) | {
    "file": {"type": "string", "format": "binary"},
    "checksum": token,
    "role": {
        "enum": [
            "main_image",
            "featured_image",
            "main_gallery",
            "floor_plans",
            "seo_social_image",
        ]
    },
    "order": {"type": "integer", "minimum": 0},
    "offer": {"type": "integer", "minimum": 0},
}
response = {
    "type": "object",
    "properties": {
        "success": boolean,
        "status": string,
        "request_id": string,
        "errors": array(string),
        "warnings": array(string),
        "changed_fields": array(string),
        "property_id": {"type": "integer"},
        "import_id": string,
        "edit_url": string,
        "preview_url": string,
        "verification_results": {},
        "property": {"type": "object"},
        "media": {},
        "version": string,
        "confirmation": token,
        "changes": {},
        "items": array({"type": "object"}),
    },
}
paths = {}


def route(method, path, name, summary, body=None, query=None):
    params = [
        {"in": "path", "name": k, "required": True, "schema": t}
        for k, t in [("id", integer), ("import_id", token), ("taxonomy", string)]
        if "{" + k + "}" in path
    ]
    params.extend(
        {"in": "query", "name": k, "schema": t} for k, t in (query or {}).items()
    )
    op = {
        "operationId": name,
        "summary": summary,
        "parameters": params,
        "responses": {
            code: {
                "description": desc,
                "content": {"application/json": {"schema": ref("Result")}},
            }
            for code, desc in [
                ("200", "Success"),
                (
                    "default",
                    "Validation, authentication, conflict, capacity or recovery error",
                ),
            ]
        },
    }
    if body:
        mime = "multipart/form-data" if name == "uploadMedia" else "application/json"
        op["requestBody"] = {"required": True, "content": {mime: {"schema": body}}}
    paths.setdefault(path, {})[method] = op


page = {"page": integer, "per_page": {"type": "integer", "minimum": 1, "maximum": 100}}
route(
    "get",
    "/health",
    "health",
    "Check dependencies, secure staging and enabled permissions.",
)
route(
    "get",
    "/schema",
    "schema",
    "Read live ACF choices, required fields, taxonomies and upload constraints before preparing a listing.",
)
route("get", "/taxonomies", "taxonomies", "List registered property taxonomies.")
route(
    "get",
    "/taxonomies/{taxonomy}",
    "terms",
    "Find existing terms and their parent IDs. Never create terms.",
    query=page | {"search": string},
)
p = "/properties"
i = "/imports"
route(
    "get",
    p,
    "searchProperties",
    "Find duplicates by reference, ID, exact title, partial project name, district, status or import key.",
    query=page
    | dict.fromkeys(
        ["title", "project_name", "district", "status", "import_reference"], string
    )
    | {"id": integer, "reference": integer},
)
route(
    "post",
    p + "/validate",
    "validateNew",
    "Dry-run a new listing before uploading images.",
    obj({"property": ref("Property")}, "property"),
)
route(
    "post",
    i,
    "createImport",
    "Start or resume a 24-hour import. Supply property_id only for an existing listing.",
    obj(
        {"project_name": string, "idempotency_key": string, "property_id": integer},
        "project_name",
        "idempotency_key",
    ),
)
i += "/{import_id}"
route("get", i, "getImport", "Read staged files, expiry and validation state.")
route(
    "post",
    i + "/media",
    "uploadMedia",
    "Stage one image. Reference as @reference in the proposed property.",
    obj(file_fields, "file", "reference", "filename", "title", "alt", "role"),
)
route(
    "post",
    i + "/validate",
    "validateImport",
    "Validate the full proposal including staged references and get confirmation digest.",
    obj({"property": ref("Property")}, "property"),
)
route(
    "post",
    i + "/commit",
    "commitImport",
    "Submit the validated property and confirmation. For updates include version. Published changes require explicit owner approval naming the ID.",
    obj(change, "property", "confirmation"),
)
route(
    "post",
    i + "/cancel",
    "cancelImport",
    "Discard this session's private staged files.",
)
p += "/{id}"
route("get", p, "getProperty", "Read listing, attachments and version.")
route(
    "get",
    p + "/preview",
    "preview",
    "Get edit and preview links for a signed-in WordPress editor.",
)
route(
    "post",
    p + "/validate",
    "validateProperty",
    "Send {} to check saved values, property for a patch comparison or rollback true for a recovery comparison.",
    obj({"property": ref("Property"), "rollback": boolean}),
)
route(
    "patch",
    p,
    "updateProperty",
    "Apply only validated fields. For published listings obtain explicit approval naming ID and changes.",
    obj(change, "property", "version", "confirmation"),
)
route(
    "post",
    p + "/rollback",
    "rollback",
    "Restore last verified snapshot with current version and rollback confirmation. Require approval for published changes.",
    obj(
        {k: v for k, v in change.items() if k != "property"}, "version", "confirmation"
    ),
)
spec = {
    "openapi": "3.1.0",
    "info": {"title": "Pera Property", "version": "1.0.0"},
    "servers": [{"url": "https://www.peraproperty.com/wp-json/pera-property/v1"}],
    "security": [{"PropertyToken": []}],
    "paths": paths,
    "components": {
        "securitySchemes": {
            "PropertyToken": {
                "type": "apiKey",
                "name": "X-Pera-Property-Token",
                "in": "header",
            }
        },
        "schemas": {
            "Property": obj(props),
            "Unit": unit,
            "Offer": offer,
            "Result": response,
        },
    },
}
(ROOT / "openapi.json").write_text(json.dumps(spec, indent=2) + "\n")
