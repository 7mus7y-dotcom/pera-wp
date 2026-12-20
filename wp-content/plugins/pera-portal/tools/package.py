"""Build the installable Portal ZIP from the plugin directory, without development dependencies."""
from pathlib import Path
import hashlib
import re
import time
import os
import sys
import zipfile

root = Path(__file__).resolve().parents[1]
output = Path(sys.argv[1] if len(sys.argv)>1 else 'pera-portal.zip').resolve()
files = [root/'pera-portal.php']
for folder in ['assets/dist', 'includes', 'templates', 'acf-json', 'data/fixtures']:
    files.extend(f for f in (root/folder).rglob('*') if f.is_file() and
                 (f.suffix in {'.php','.css','.js','.json','.txt','.svg','.woff2'} or f.name == '.build'))
for path in re.findall(r"PERA_PORTAL_PATH \. '/([^']+)'", (root/'includes/bootstrap.php').read_text()):
    if root/path not in files:
        raise SystemExit('Missing bootstrap dependency '+path)
for module in re.findall(r"pera_suite_module\('([a-z]+)'", '\n'.join(p.read_text() for p in (root/'includes/suite').glob('*.php'))):
    if root/'assets/dist'/(module+'.js') not in files:
        raise SystemExit('Missing script for '+module)
for name in ('portal-3d.js','portal-viewer.js','office.js','showroom.js','desk.js','inventory.js','THIRD-PARTY.txt'):
    if root/'assets/dist'/name not in files:
        raise SystemExit('Missing '+name)
built=time.gmtime(int(os.getenv('SOURCE_DATE_EPOCH',str(int(time.time())))))[:6]
with zipfile.ZipFile(output,'x',zipfile.ZIP_DEFLATED) as archive:
    for file in sorted(files):
        if file.is_symlink() or not file.resolve().is_relative_to(root):
            raise SystemExit('Refusing linked file '+str(file))
        info=zipfile.ZipInfo('pera-portal/'+file.relative_to(root).as_posix(),built)
        info.external_attr=0o100644 << 16
        archive.writestr(info,file.read_bytes(),compress_type=zipfile.ZIP_DEFLATED)
with zipfile.ZipFile(output) as archive:
    if archive.testzip():
        raise SystemExit('ZIP verification failed')
print(hashlib.sha256(output.read_bytes()).hexdigest(),output)
