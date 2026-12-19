// Adapted from Arvea scene/building.js and scene/sun.js. See THIRD-PARTY.txt.
import * as THREE from 'three';
const SEG = 96;
export function outlinePoints(floor, grow = 0, wave = 0) {
  const p = {d: 13, maxX: 11};
  const a = 11;
  const c = p.d / 2;
  const n = 3.2;
  const pts = [];
  for (let i = 0; i < SEG; i++) {
    const t = (i / SEG) * Math.PI * 2;
    const ct = Math.cos(t);
    const st = Math.sin(t);
    const r = Math.pow(Math.pow(Math.abs(ct) / a, n) + Math.pow(Math.abs(st) / c, n), -1 / n);
    const g = grow + wave * (0.5 + 0.5 * Math.sin(t * 3 + floor * 0.85));
    pts.push([Math.min((r + g) * ct, p.maxX + g), (r + g) * st]);
  }
  return pts;
}


export function prism(pts, y0, y1) {
  const shape = new THREE.Shape();
  pts.forEach(([x, z], i) => (i ? shape.lineTo(x, -z) : shape.moveTo(x, -z)));
  shape.closePath();
  const geo = new THREE.ExtrudeGeometry(shape, { depth: y1 - y0, bevelEnabled: false, curveSegments: 1 });
  geo.rotateX(-Math.PI / 2);
  geo.translate(0, y0, 0);
  return geo;
}


const DEG = Math.PI / 180;
const clamp = THREE.MathUtils.clamp;
export function solarPosition(dayOfYear, hour, latitude = 41) {
  const lat = latitude * DEG;
  const decl = 23.44 * DEG * Math.sin((2 * Math.PI * (284 + dayOfYear)) / 365);
  const H = (hour - 12) * 15 * DEG;
  const sinEl = Math.sin(lat) * Math.sin(decl) + Math.cos(lat) * Math.cos(decl) * Math.cos(H);
  const elevation = Math.asin(clamp(sinEl, -1, 1));
  let azimuth = Math.atan2(Math.sin(H), Math.cos(H) * Math.sin(lat) - Math.tan(decl) * Math.cos(lat)) + Math.PI;
  azimuth = ((azimuth % (2 * Math.PI)) + 2 * Math.PI) % (2 * Math.PI);
  return { azimuth, elevation, declination: decl };
}

/** Unit vector pointing from the ground towards the sun (+X east, -Z north). */
export function sunDirection(azimuth, elevation, target = new THREE.Vector3()) {
  const c = Math.cos(elevation);
  return target.set(c * Math.sin(azimuth), Math.sin(elevation), -c * Math.cos(azimuth));
}
