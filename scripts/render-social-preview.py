"""Renders scripts/social-preview.html to the two social sharing images with headless Chrome. Needs Pillow."""
import os, subprocess, tempfile
from pathlib import Path
from PIL import Image

root = Path(__file__).resolve().parent.parent
chrome = os.environ.get('KERJAYAKU_CHROME', 'C:/Program Files/Google/Chrome/Application/chrome.exe')
source = (root / 'scripts' / 'social-preview.html').as_uri()

with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as work:
    for query, name in (('', 'social-preview.png'), ('?lang=ms', 'social-preview-ms.png')):
        shot = Path(work) / name
        # The window is taller than the card because headless Chrome can keep some height for itself.
        subprocess.run([chrome, '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run',
                        f'--user-data-dir={Path(work) / "profile"}', '--allow-file-access-from-files',
                        '--force-device-scale-factor=2', '--window-size=1200,800', '--virtual-time-budget=5000',
                        f'--screenshot={shot}', source + query], check=True, timeout=90, capture_output=True)
        # Drawn at twice the size and scaled down so the text on the devices stays crisp.
        card = Image.open(shot).convert('RGB').crop((0, 0, 2400, 1260)).resize((1200, 630), Image.Resampling.LANCZOS)
        target = root / 'public' / 'img' / name
        # Full colour: a 256-colour palette washes out the crimson and Mochi.
        card.save(target, optimize=True)
        assert target.stat().st_size < 600_000, 'Too large for chat apps to show the large preview.'
        print(name, card.size, round(target.stat().st_size / 1024), 'KB')
