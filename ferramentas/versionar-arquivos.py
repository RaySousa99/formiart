#!/usr/bin/env python3
"""
Marca a versão dos CSS e JS nas páginas do site (?v=XXXXXXXX).

Rode depois de mudar qualquer arquivo em css/ ou js/:
    python ferramentas/versionar-arquivos.py

Por quê: o navegador guarda CSS e JS por 1 dia (deixa o site rápido).
Com a marca, quando um arquivo muda o endereço muda junto e todo
visitante recebe a versão nova na hora; se nada mudou, segue do cache.
A marca são os 8 primeiros caracteres do SHA-256 do arquivo.
"""
import hashlib, pathlib, re

RAIZ = pathlib.Path(__file__).resolve().parent.parent
PADRAO = re.compile(r'((?:href|src)="/?)((?:css|js)/[a-z0-9_\-]+\.(?:css|js))(?:\?v=[0-9a-f]+)?(")')

def marca(caminho: str) -> str:
    return hashlib.sha256((RAIZ / caminho).read_bytes()).hexdigest()[:8]

mudou = 0
for pagina in sorted(RAIZ.glob('*.html')):
    texto = pagina.read_text(encoding='utf-8')
    novo = PADRAO.sub(lambda m: f'{m.group(1)}{m.group(2)}?v={marca(m.group(2))}{m.group(3)}' if (RAIZ / m.group(2)).is_file() else m.group(0), texto)
    if novo != texto:
        pagina.write_text(novo, encoding='utf-8')
        mudou += 1
        print('atualizada:', pagina.name)
print(f'{mudou} página(s) atualizada(s).')
