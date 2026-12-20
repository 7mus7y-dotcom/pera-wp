"""Validate the exact Portal installer, including files WordPress may never request during activation."""
from pathlib import Path, PurePosixPath
import re
import sys
import zipfile

plugin = Path('wp-content/plugins/pera-portal')
archive = zipfile.ZipFile(sys.argv[1])
entries = set(archive.namelist())
if len(entries) != len(archive.namelist()) or archive.testzip():
    raise SystemExit('Corrupt installer or duplicate entry')
for name in entries:
    parts = PurePosixPath(name).parts
    if not parts or parts[0] != plugin.name or '..' in parts or '\\' in name:
        raise SystemExit('Unexpected installer path ' + name)
for pattern in ['pera-portal.php', 'includes/**/*.php', 'templates/**/*.php', 'acf-json/**/*.json', 'assets/dist/**/*']:
    for source in plugin.glob(pattern):
        if source.is_file() and source.suffix != '.map':
            name = source.relative_to(plugin.parent).as_posix()
            if name not in entries or archive.read(name) != source.read_bytes():
                raise SystemExit(f'Missing or changed in installer: {name}')

runtime = 'pera-portal/assets/dist/'
required = ['appearance.js','identity.css','portal-ui.css','portal-compat.css','portal-viewer.css',
            'office.css','desk.css','quote.css','symbols.svg','pera.svg','fonts/OFL.txt']
required += ['fonts/Montserrat-'+weight+'.woff2' for weight in ('Regular','Bold','ExtraBold')]
for asset in required:
    if not archive.read(runtime + asset):
        raise SystemExit('Empty asset: ' + asset)
for name in sorted(entries):
    if not name.endswith(('.php', '.js', '.css')):
        continue
    source = archive.read(name).decode()
    if re.search(r'(?im)^\s*[*# /]*Requires Plugins\s*:\s*\S+',source):
        raise SystemExit('Mandatory plugin dependency in ' + name)
    if re.search(r'(?i)\bperaproperty\.com\b|\b(?:get_template_directory|get_stylesheet_directory)(?:_uri)?\s*\(|/wp-content/(?:themes/|plugins/(?!pera-portal/))|\b(?:PERACRM_PATH|PERA_MANAGE_DIR|PERA_ML_DIR|WP_PLUGIN_DIR)\b', source):
        raise SystemExit('Host site or sibling path in ' + name)
    if name.endswith('.php'):
        for call in re.findall(r'\b((?:peracrm|pera_(?:ui|ml|currency|manage))_\w+)\s*\(', source):
            if (name,call) not in {
                ('pera-portal/includes/capabilities.php','peracrm_user_can_access_crm'),
                ('pera-portal/includes/assets/ui.php','pera_ui_enqueue')
            } or not re.search(r"function_exists\(\s*['\"]"+call+r"['\"]\s*\)",source):
                raise SystemExit(f'Unreviewed companion call {call} in {name}')
    if name.endswith('.css'):
        for url in re.findall(r'''url\(\s*['"]?([^'")\s]+)''', source, re.I):
            if url.startswith(('data:','#')):
                continue
            ref = url.split('?')[0].split('#')[0]
            if (PurePosixPath(name).parent / ref).as_posix() not in entries:
                raise SystemExit(f'Unbundled asset {url} in {name}')
print(f'{len(entries)} Portal package entries checked')
