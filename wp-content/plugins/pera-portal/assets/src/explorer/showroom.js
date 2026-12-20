import * as T from 'three';
import {OrbitControls} from 'three/addons/controls/OrbitControls.js';
import {GLTFLoader} from 'three/addons/loaders/GLTFLoader.js';

export async function present(host,url,night) {
    const manager=new T.LoadingManager();
    manager.setURLModifier(path=>{
        if (!/^(blob:|data:)/.test(path) && path!==url) throw Error('Use a self-contained GLB.');
        return path;
    });
    const {scene:model}=await new GLTFLoader(manager).loadAsync(url);
    if (!host.isConnected) return;
    const scene=new T.Scene();
    const bounds=new T.Box3().setFromObject(model);
    const radius=bounds.getSize(new T.Vector3()).length()/2;
    if (!Number.isFinite(radius) || radius<=0) throw Error('Empty model');
    model.position.sub(bounds.getCenter(new T.Vector3()));
    const camera=new T.PerspectiveCamera(42,1,radius/1000,radius*40);
    camera.position.set(1.8,.9,2.4).multiplyScalar(radius);
    const renderer=new T.WebGLRenderer({antialias:true});
    renderer.setPixelRatio(Math.min(devicePixelRatio,1.75));
    renderer.toneMapping=T.ACESFilmicToneMapping;
    scene.background=new T.Color(night?0x101d35:0xe4eef7);
    const light=new T.DirectionalLight(night?0x9ebdf3:0xfff4df,night?.5:2.4);
    light.position.set(3,5,2);
    scene.add(model,light,new T.HemisphereLight(0xffffff,0x888077,night?.32:1.8));
    host.replaceChildren(renderer.domElement);
    const controls=new OrbitControls(camera,renderer.domElement);
    controls.minDistance=radius*.05;controls.maxDistance=radius*10;
    const draw=()=>renderer.render(scene,camera);
    controls.addEventListener('change',draw);
    const resize=new ResizeObserver(()=>{
        const w=host.clientWidth,h=host.clientHeight;
        if (!w || !h) return;
        renderer.setSize(w,h);camera.aspect=w/h;camera.updateProjectionMatrix();draw();
    });
    resize.observe(host);
    const cleanup=new MutationObserver(()=>{
        if (host.isConnected) return;
        cleanup.disconnect();resize.disconnect();controls.dispose();
        model.traverse(n=>{
            n.geometry?.dispose();
            for (const material of [n.material].flat().filter(Boolean)) {
                for (const item of Object.values(material)) if(item?.isTexture) item.dispose();
                material.dispose();
            }
        });
        renderer.dispose();renderer.forceContextLoss();
    });
    cleanup.observe(document.body,{subtree:true,childList:true});
}
