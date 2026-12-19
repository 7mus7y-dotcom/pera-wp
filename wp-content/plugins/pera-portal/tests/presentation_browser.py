"""Render the production GLB bundle with a synthetic self-contained triangle and simulate remote session expiry."""
import json
import os
import struct
from pathlib import Path
from playwright.sync_api import sync_playwright,expect

def model():
    data=struct.pack('<9f',-1,-1,0,1,-1,0,0,1,0)
    scene={'asset':{'version':'2.0'},'scene':0,'scenes':[{'nodes':[0]}],'nodes':[{'mesh':0}],
           'meshes':[{'primitives':[{'attributes':{'POSITION':0}}]}],
           'buffers':[{'byteLength':len(data)}],'bufferViews':[{'buffer':0,'byteLength':len(data)}],
           'accessors':[{'bufferView':0,'componentType':5126,'count':3,'type':'VEC3','min':[-1,-1,0],'max':[1,1,0]}]}
    doc=json.dumps(scene).encode()
    doc+=b' '*(-len(doc)%4)
    return struct.pack('<4sIII4s',b'glTF',2,len(doc)+len(data)+28,len(doc),b'JSON')+doc+struct.pack('<I4s',len(data),b'BIN\0')+data

calls=[]
def serve(route):
    req=route.request
    if req.url.endswith('/screen'):
        assert req.post_data_json=={'owner':'7','token':'test'}
        calls.append(1)
        if len(calls)>1:
            return route.fulfill(status=404,json={})
        return route.fulfill(json={'title':'Block A','media':'https://portal.test/example.glb','mode':'3D'})
    if req.url.endswith('.js') or req.url.endswith('.css'):
        return route.fulfill(path=Path('assets/dist')/req.url.split('/')[-1])
    if req.url.endswith('.glb'):
        return route.fulfill(body=model(),content_type='model/gltf-binary')
    return route.fulfill(content_type='text/html',body='<link rel="stylesheet" href="/office.css"><main id="ps-screen" data-screen="/screen"></main><script src="/presentation.js"></script>')

with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox','--use-angle=swiftshader','--enable-unsafe-swiftshader'])
    page=browser.new_page()
    errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.route('**/*',serve)
    page.goto('https://portal.test/#7.test')
    expect(page.locator('canvas')).to_be_visible(timeout=3800)
    expect(page.get_by_text('This session has ended.')).to_be_visible(timeout=6500)
    assert not errors,errors
    browser.close()
    print('3D model viewer and session expiry passed')
