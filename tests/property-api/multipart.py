import io
import os
import uuid

import requests
from PIL import Image


def call(route, data, expected=200, **kw):
    r = requests.post(
        "http://127.0.0.1:19019/pera-property/v1" + route,
        headers={
            "X-Pera-Property-Token": os.environ["PPA_TEST_TOKEN"],
            "X-Test-Mismatch": "yes" if fail else None,
        },
        **({"data": data} if kw else {"json": data}),
        **kw,
    )
    assert r.status_code == expected, (route, r.status_code, r.text[:900])
    return r.json()


for fail in [True, False]:
    key = uuid.uuid4().hex[:12]
    s = call("/imports", {"idempotency_key": key, "project_name": "Private " + key})
    path = "/imports/" + s["import_id"]
    for i, role in enumerate(["main_image", "main_gallery", "floor_plans"]):
        f = io.BytesIO()
        Image.new("RGB", (500, 300), (i * 80, 140, 100)).save(f, format="JPEG")
        row = {
            "role": role,
            "reference": "photo" + str(i),
            "filename": "istanbul-view-" + str(i) + ".jpg",
            "title": "Istanbul " + str(i),
            "alt": "A view " + str(i),
        }
        if i == 2:
            row["offer"] = 0
        for j in range(2):
            media = call(
                path + "/media",
                row,
                files={"file": ("raw.jpg", f.getvalue(), "image/jpeg")},
            )
        assert len(media["media"]) == i + 1
    call(path + "/media", row, 422, files={"file": ("bad.jpg", b"bad", "image/jpeg")})
    p = {
        "title": "Homes " + key,
        "slug": "homes-" + key,
        "excerpt": "Homes for sale.",
        "about_this_project": "<p>Homes.</p>",
        "project_name": "Private " + key,
        "district": ["Eyup"],
        "property_type": ["Residential"],
        "special": ["Project"],
        "v2_units": [
            {"v2_bedrooms": 2, "v2_gross_size_min": 75, "v2_price_usd_min": 350000}
        ],
        "main_image": "@photo0",
        "featured_image": "@photo0",
        "main_gallery": ["@photo1"],
        "floor_plans": ["@photo2"],
        "fp_check_box": True,
        "offers": [{"type": "2+1", "list_price": 350000, "floor_plan_id": "@photo2"}],
    }
    dry = call(path + "/validate", {"property": p})
    if fail:
        error = call(
            path + "/commit", {"property": p, "confirmation": dry["confirmation"]}, 500
        )
        assert error["recovered"], error
        continue
    r = call(path + "/commit", {"property": p, "confirmation": dry["confirmation"]})
    assert r["property"]["floor_plans"] == [r["property"]["offers"][0]["floor_plan_id"]]
    assert len(r["media"]) == 3
    print("PASS multipart, retry, invalid bytes, gallery, plan and featured image")
