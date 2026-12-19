import * as T from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { outlinePoints, prism, solarPosition, sunDirection } from './arvea.js';

export function mount(host, onLoss) {
    const canvas = host.querySelector('canvas');
    const renderer = new T.WebGLRenderer({ canvas, alpha: true, antialias: true });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.75));
    const scene = new T.Scene();
    const camera = new T.OrthographicCamera(-20, 20, 20, -20, 0.1, 2000);
    const controls = new OrbitControls(camera, canvas);
    controls.enablePan = false;
    controls.maxPolarAngle = Math.PI * 0.48;
    controls.minZoom = 0.55;
    controls.maxZoom = 5;
    const sun = new T.DirectionalLight(0xffedce, 2);
    scene.add(sun, new T.HemisphereLight(0xf5fbff, 0xafb9c4, 1.9));
    const model = new T.Group();
    scene.add(model);
    const draw = () => renderer.render(scene, camera);
    let span = 32, level = 0, entries = [], floorClick;
    const reset = () => {
        camera.zoom = 1;
        camera.position.set(42, 46 + level / 2, 76);
        controls.target.set(0, level / 2, 0);
        controls.update();
        resize();
    };
    function resize() {
        const {clientWidth: w, clientHeight: h} = canvas;
        if (!w || !h) return;
        renderer.setSize(w, h, false);
        const scale = Math.max(32 / w, span / h) / 2;
        camera.left = -w * scale;
        camera.right = w * scale;
        camera.top = h * scale;
        camera.bottom = -h * scale;
        camera.updateProjectionMatrix();
        draw();
    }
    const observer = new ResizeObserver(resize);
    observer.observe(canvas);
    controls.addEventListener('change', draw);
    const abort = new AbortController();
    const listen = (el, event, fn) => el.addEventListener(event, fn, {signal: abort.signal});
    listen(canvas, 'webglcontextlost', onLoss);
    listen(host.querySelector('[data-reset]'), 'click', reset);
    const time = host.querySelector('input');
    const season = host.querySelector('select');
    function light() {
        const {azimuth, elevation} = solarPosition(+season.value, +time.value);
        sunDirection(azimuth, elevation, sun.position);
        sun.intensity = elevation > 0 ? 2.15 : 0;
        host.querySelector('output').textContent = time.value + ':00';
        draw();
    }
    listen(time, 'input', light);
    listen(season, 'change', light);
    light();

    function add(geometry, colour, action) {
        const mesh = new T.Mesh(geometry, new T.MeshStandardMaterial({ color: colour }));
        mesh.userData.action = action;
        model.add(mesh);
        return mesh;
    }
    function clear() {
        for (const mesh of model.children) {
            if (mesh.isInstancedMesh) mesh.dispose();
            mesh.geometry.dispose();
            mesh.material.dispose();
        }
        model.clear();
        entries = [];
        host.querySelector('[data-units]').replaceChildren();
        host.querySelector('[data-tip]').textContent = '';
    }
    // The same slot order as the floor API keeps segments fixed as filters change.
    function segment(index, slot, count) {
        const points = outlinePoints(index);
        if (count === 1) return points;
        const steps = Math.max(2, Math.ceil(points.length / count));
        const shape = [[0,0]];
        for (let j = 0; j <= steps; j++) {
            const x = (slot + j / steps) * points.length / count;
            const i = Math.floor(x);
            shape.push(points[i % points.length].map((a,k) =>
                T.MathUtils.lerp(a, points[(i+1) % points.length][k], x-i)));
        }
        return shape;
    }
    let overview = false;
    function buildOverview(floors, inventory, visit) {
        clear();
        overview = true;
        level = floors.length * 3.3;
        span = 26 + level;
        const levels = new Map(floors.map((f,i) => [Number(f.id), i]));
        add(prism(outlinePoints(0, 2), -0.9, -0.25), 0x294456);
        floors.forEach((floor, i) => {
            const y = i * 3.3;
            add(prism(outlinePoints(i, 0.4), y-0.25, y+0.12), 0xe2e8ea);
            add(prism(outlinePoints(i, -0.35), y+0.12, y+3.05), 0x385268);
        });
        for (const unit of inventory.matches) {
            const index = levels.get(Number(unit.floor_id));
            if (index == null) continue;
            const count = inventory.layout[unit.floor_id];
            const y = index * 3.3;
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = unit.unit_code + ' · ' + (floors[index].title || unit.floor_number);
            button.style.setProperty('--swatch', '#ffc253');
            button.onclick = () => visit(unit);
            host.querySelector('[data-units]').append(button);
            const mesh = add(prism(segment(index,unit.slot,count), y+0.2, y+2.98),
                0xffc253, {button, act:button.onclick});
            const angle = (unit.slot+0.5)*2*Math.PI/count;
            if (count > 1) mesh.position.set(0.16*Math.cos(angle),0,0.16*Math.sin(angle));
        }
        reset();
        sync();
    }
    function build(rows, floors, current, changeFloor) {
        clear();
        overview = false;
        floorClick = changeFloor;
        const index = Math.max(0, floors.findIndex(f => Number(f.id) === current));
        level = index * 3.3;
        span = 26 + level;
        // Cut away the upper storeys so all homes on this floor can be picked.
        add(prism(outlinePoints(0, 2), -0.9, -0.25), 0x294456);
        for (let i = 0; i <= index; i++) {
            const y = i * 3.3;
            const action = i < index ? {floor: floors[i]} : null;
            add(prism(outlinePoints(i, 0.6, 0.65), y - 0.25, y + 0.12), 0xf6eddf, action);
            if (!action) continue;
            const facade = outlinePoints(i);
            add(prism(facade, y + 0.12, y + 3.05), 0x426178, action);
            const frames = new T.InstancedMesh(new T.BoxGeometry(0.12, 2.93, 0.12),
                new T.MeshStandardMaterial({color:0xd4cbb4}), facade.length / 2);
            for (let j = 0; j < facade.length; j += 2) {
                const [x,z] = facade[j];
                frames.setMatrixAt(j/2, new T.Matrix4().makeTranslation(x, y + 1.58, z));
            }
            frames.userData.action = action;
            model.add(frames);
            add(prism(outlinePoints(i, 0.25, 0.25), y + 0.15, y + 0.94), 0x86a5af, action);
        }
        const list = host.querySelector('[data-units]');
        const cols = {available: '#86efac', reserved: '#fdba74', sold: '#fca5a5'};
        entries = rows.map(({unit, element, status}, i) => {
            const shape = segment(index, i, rows.length);
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = unit.unit_code + ' · ' + status;
            const act = shiftKey => element.dispatchEvent(new MouseEvent('click', {bubbles:true, shiftKey}));
            button.onclick = e => act(e.shiftKey);
            list.append(button);
            const mesh = add(prism(shape, level+0.15, level+2.95), cols[status], {button, act});
            mesh.scale.set(0.98,1,0.98);
            const mid = shape[Math.floor(shape.length / 2)];
            if (rows.length > 1) mesh.position.set(mid[0]*0.02, 0, mid[1]*0.02);
            return {button, element, mesh, colour:cols[status]};
        });
        reset();
        sync();
    }
    function sync() {
        for (const {element, button, mesh, colour} of entries) {
            const selected = element.classList.contains('is-selected');
            button.hidden = element.classList.contains('is-hidden');
            mesh.visible = !button.hidden;
            button.setAttribute('aria-pressed', String(selected));
            const fill = element.style.getPropertyValue('--unit-heat-fill') || colour;
            button.style.setProperty('--swatch', fill);
            // Three.js expects commas in HSL, while the SVG heat map uses spaces.
            mesh.material.color.set(selected ? '#208dd4' : fill.replace(/ +/g, ','));
            mesh.position.y = selected ? 0.85 : 0;
        }
        const selected = entries.find(e => e.mesh.visible && e.element.classList.contains('is-selected'));
        const star = host.querySelector('[data-save]');
        star.disabled = !selected;
        star.textContent = selected?.element.classList.contains('is-shortlisted') ? 'Remove from shortlist' : 'Shortlist';
        star.onclick = () => selected?.mesh.userData.action.act(true);
        draw();
    }
    const ray = new T.Raycaster();
    function pick(event) {
        const rect = canvas.getBoundingClientRect();
        ray.setFromCamera(new T.Vector2(2*(event.clientX-rect.left)/rect.width-1,
            1-2*(event.clientY-rect.top)/rect.height),camera);
        return ray.intersectObjects(model.children.filter(m => m.visible),false)[0]?.object.userData.action;
    }
    let down;
    listen(canvas,'pointerdown',e => {down = e.isPrimary ? e : null;});
    listen(canvas,'pointerup',e => {
        if (!down || down.pointerId !== e.pointerId || Math.hypot(e.clientX-down.clientX,e.clientY-down.clientY)>5) return;
        const action = pick(e);
        if (action?.floor) floorClick(action.floor.id);
        else action?.act(e.shiftKey);
    });
    listen(canvas,'pointermove',e => {
        if (e.buttons) return;
        const action = pick(e);
        canvas.style.cursor = action ? 'pointer' : 'grab';
        host.querySelector('[data-tip]').textContent = action?.button?.textContent || action?.floor?.title || '';
    });
    listen(canvas,'pointerleave',() => {host.querySelector('[data-tip]').textContent = '';});
    return {build, buildOverview, get overview() { return overview; }, sync, destroy() {
        abort.abort();
        observer.disconnect();
        controls.dispose();
        clear();
        renderer.dispose();
    }};
}
