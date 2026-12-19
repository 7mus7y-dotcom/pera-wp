# Pera Portal 3D explorer

The Portal shell lazy-loads the bundled ES module when an advisor chooses 3D.
WordPress serves the bundle locally. No Node process or CDN is needed on the server.
Run `sh build.sh` from this directory with Node 22 and npm to rebuild after editing.
Commit the generated portal-3d.js and THIRD-PARTY.txt together.

Geometry and solar functions in arvea.js are adapted from
https://github.com/V-Gokul/arvea-3d-realestate (src/scene/building.js and src/scene/sun.js).
Keep the MIT notices for Arvea and Three.js with distributions.

The cutaway places the active floor on top of preceding floors in Portal selector order.
Segments represent matched SVG units in response order, with equal angular intervals.
They do not describe real areas, orientations, views, shading or relative positions.
Lighting uses illustrative solar time at 41° N. For an architectural model replace this
geometry with validated meshes keyed by building, floor and unit code.
Only units already linked to the loaded plan can be selected. Selection delegates to the
existing SVG handlers. Existing floor changes reset the shortlist. No new API or write path.

## Verification

Run `python smoke.py` with Python Playwright and its Chromium installed. Set CHROMIUM
to use a specific browser executable. Tests use mock REST responses and a stripped PHP
template. Also check a signed-in staging building on a physical touch device, including
changing floor, switching views, shortlisting, price colours and printing the 2D plan.
