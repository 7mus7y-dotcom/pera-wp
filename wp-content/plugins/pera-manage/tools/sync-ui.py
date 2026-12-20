"""Pin the runtime assets for installations without the Pera UI plugin."""
from pathlib import Path
import sys

root = Path(__file__).resolve().parents[1]
kit = root.parent / 'pera-ui/assets'
target = root / 'vendor/pera-ui/assets'
files = ['loader.php','js/appearance.js','pera.svg','icons/symbols.svg']
files += ['css/'+name+'.css' for name in 'identity typography layout buttons cards forms tables navigation notifications modals utilities'.split()]
files += ['fonts/OFL.txt'] + ['fonts/Montserrat-'+name+'.woff2' for name in ('Regular','Bold','ExtraBold')]
for name in files:
    payload = (kit/name).read_bytes()
    output = target/name
    if '--check' in sys.argv:
        if not output.is_file() or output.read_bytes() != payload:
            sys.exit('Stale Pera UI asset: '+name)
    else:
        output.parent.mkdir(parents=True,exist_ok=True)
        output.write_bytes(payload)
