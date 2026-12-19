import {solarPosition, sunDirection} from './arvea.js';

const cross = (a,b) => a[0]*b[1] - a[1]*b[0];
const minus = (a,b) => [a[0]-b[0],a[1]-b[1]];

// Test the side faces and underside of a vertical prism against an upward solar ray.
function intersects(origin, direction, volume) {
    const lo = Math.max(0,(volume.base-origin.y)/direction.y);
    const hi = (volume.base+volume.height-origin.y)/direction.y;
    if (hi <= lo) return false;
    const p = [origin.x,origin.z], d = [direction.x,direction.z];
    const x = p[0]+lo*d[0], z = p[1]+lo*d[1];
    let inside = false;
    const ring = volume.outline;
    for (let i=0; i<ring.length; i++) {
        const a = ring[i], b = ring[(i+1)%ring.length];
        if ((a[1]>z)!==(b[1]>z) && x < (b[0]-a[0])*(z-a[1])/(b[1]-a[1])+a[0]) inside = !inside;
        const edge = minus(b,a), det = cross(d,edge);
        if (Math.abs(det)<1e-9) continue;
        const offset = minus(a,p);
        const t = cross(offset,edge)/det, u = cross(offset,d)/det;
        if (t>lo && t<hi && u>=0 && u<=1) return true;
    }
    return inside;
}

export function sunlight(model, floor, unit, day, hour) {
    if (!unit.facades.length) return null;
    const ring = unit.outline;
    const sign = Math.sign(ring.reduce((area,p,i) => area+cross(p,ring[(i+1)%ring.length]),0));
    const samples = unit.facades.map(i => {
        const a = ring[i], b = ring[(i+1)%ring.length];
        const [dx,dz] = minus(b,a);
        const length = Math.hypot(dx,dz);
        const nx = sign*dz/length, nz = -sign*dx/length;
        return {nx,nz,x:(a[0]+b[0])/2+nx*0.02,z:(a[1]+b[1])/2+nz*0.02,y:floor.base+floor.height/2};
    });
    const volumes = model.floors.concat(model.surroundings);
    function lit(at) {
        const {elevation,azimuth} = solarPosition(day,at,model.latitude);
        if (elevation<=0) return false;
        const dir = sunDirection(azimuth,elevation);
        return samples.some(point => point.nx*dir.x+point.nz*dir.z>0 &&
            !volumes.some(v => intersects(point,dir,v)));
    }
    let minutes=0;
    for (let m=5; m<1440; m+=10) if (lit(m/60)) minutes+=10;
    return {minutes, now:lit(hour)};
}

export function modelBounds(model) {
    let xmin=Infinity,xmax=-Infinity,zmin=Infinity,zmax=-Infinity,base=Infinity,top=-Infinity;
    for (const f of model.floors) {
        for (const [x,z] of f.outline) {
            xmin=Math.min(xmin,x); xmax=Math.max(xmax,x);
            zmin=Math.min(zmin,z); zmax=Math.max(zmax,z);
        }
        base=Math.min(base,f.base);
        top=Math.max(top,f.base+f.height);
    }
    return {x:(xmin+xmax)/2,z:(zmin+zmax)/2,base,scale:24/Math.max(Math.hypot(xmax-xmin,zmax-zmin), (top-base)/3, 1)};
}
