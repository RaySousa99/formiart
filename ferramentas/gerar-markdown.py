#!/usr/bin/env python3
"""
Gera as versões em Markdown das páginas (markdown/*.md) e o llms.txt.

Rode depois de mudar textos, páginas ou as obras padrão do site:
    python ferramentas/gerar-markdown.py

Por quê: assistentes de IA que pedem "Accept: text/markdown" recebem o
conteúdo limpo, sem HTML (bem menos texto para ler). O .htaccess entrega
estes arquivos nesse caso. Só usa a biblioteca padrão do Python.
"""
import html, json, pathlib, re
from html.parser import HTMLParser

RAIZ = pathlib.Path(__file__).resolve().parent.parent
SITE = 'https://formiart.com.br/'
SAIDA = RAIZ / 'markdown'

class ParaMarkdown(HTMLParser):
    """Converte o <main> de uma página em Markdown simples."""
    PULAR = {'script', 'style', 'svg', 'noscript', 'form', 'button', 'figure', 'video', 'dialog'}

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.saida, self.linha, self.pular, self.link = [], '', 0, None
        self.dentro_main = False
        self.pilha = []

    def quebra(self):
        t = re.sub(r'\s+', ' ', self.linha).strip()
        if t: self.saida.append(t)
        self.linha = ''

    VAZIAS = {'img', 'br', 'hr', 'input', 'meta', 'link', 'source', 'track', 'wbr', 'area', 'col', 'embed'}

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'main': self.dentro_main = True
        if not self.dentro_main: return
        if tag == 'br': self.linha += ' '; return
        if tag in self.VAZIAS: return
        esconde = tag in self.PULAR or 'hidden' in a or a.get('aria-hidden') == 'true'
        self.pilha.append((tag, esconde))
        if esconde: self.pular += 1; return
        if self.pular: return
        if tag in ('h1', 'h2', 'h3'): self.quebra(); self.linha = '#' * int(tag[1]) + ' '
        elif tag in ('p', 'summary', 'div', 'section', 'nav', 'ul', 'details'): self.quebra()
        elif tag == 'li': self.quebra(); self.linha = '- '
        elif tag in ('strong', 'b'): self.linha += '**'
        elif tag == 'a':
            href = a.get('href') or ''
            if href and not href.startswith('#') and 'data-whatsapp' not in a:
                self.link = href if href.startswith('http') else SITE + href.lstrip('./')
                self.linha += '['

    def handle_endtag(self, tag):
        if tag == 'main': self.quebra(); self.dentro_main = False; self.pilha = []; self.pular = 0; return
        if not self.dentro_main or tag in self.VAZIAS: return
        # fecha até a tag certa (HTML às vezes deixa tags abertas)
        esconde = False
        while self.pilha:
            t, e = self.pilha.pop()
            if e: self.pular -= 1
            if t == tag: esconde = e; break
        if esconde or self.pular: return
        if tag in ('h1', 'h2', 'h3', 'p', 'li', 'summary', 'details'): self.quebra()
        elif tag in ('strong', 'b'): self.linha += '**'
        elif tag == 'a' and self.link: self.linha += f']({self.link})'; self.link = None

    def handle_data(self, data):
        if self.dentro_main and not self.pular: self.linha += data

def dados_do_site():
    js = (RAIZ / 'js' / 'dados.js').read_text(encoding='utf-8')
    obras = re.findall(r"\{ titulo: '([^']*)', categoria: '([a-z]+)', rotulo: '[^']*', foto: '([^']*)'", js)
    faq = re.findall(r"\{ pergunta: '([^']*)', resposta: '([^']*)' \}", js)
    return obras, faq

def converter(pagina: pathlib.Path) -> str:
    texto = pagina.read_text(encoding='utf-8')
    p = ParaMarkdown(); p.feed(texto)
    titulo = html.unescape(re.search(r'<title>([^<]*)</title>', texto).group(1))
    desc = html.unescape(re.search(r'<meta name="description" content="([^"]*)"', texto).group(1))
    url = SITE + ('' if pagina.stem == 'index' else pagina.name)
    linhas, anterior = [], None
    for l in p.saida:
        # tira marcadores vazios, números soltos de etapas e botões sem link
        if l == '-' or re.fullmatch(r'- \d+', l) or l in ('Pedir orçamento Ver obras', 'Pedir orçamento', 'Chamar no WhatsApp'): continue
        if l != anterior: linhas.append(l)
        anterior = l
    corpo = ''
    for i, l in enumerate(linhas):
        junto = i and l.startswith('- ') and linhas[i - 1].startswith('- ')
        corpo += ('\n' if junto else ('\n\n' if i else '')) + l
    return f'---\ntitle: "{titulo}"\nurl: {url}\ndescription: "{desc}"\n---\n\n{corpo}\n'

CATEGORIA = {'rodape': 'rodapes.html', 'ripado': 'ripados.html', 'vinilico': 'piso-vinilico.html', 'boiserie': 'boiseries.html'}

def lista_obras(obras, cat=None):
    sel = [o for o in obras if not cat or o[1] == cat]
    return '\n'.join(f'- {t} ({SITE}{f})' for t, c, f in sel)

def main():
    SAIDA.mkdir(exist_ok=True)
    obras, faq = dados_do_site()
    perguntas = '\n\n'.join(f'### {q}\n\n{r}' for q, r in faq)
    paginas = sorted(p for p in RAIZ.glob('*.html') if p.stem != '404')
    for pg in paginas:
        md = converter(pg)
        cat = next((c for c, f in CATEGORIA.items() if f == pg.name), None)
        if pg.stem in ('index', 'obras') or cat:
            md += '\n## Obras' + (' deste serviço' if cat else '') + '\n\n' + lista_obras(obras, cat) + '\n'
        if pg.stem == 'index':
            md += '\n## Perguntas frequentes\n\n' + perguntas + '\n'
        (SAIDA / f'{pg.stem}.md').write_text(md, encoding='utf-8')
        print('markdown:', pg.stem)

    def resumo(nome):
        t = (RAIZ / nome).read_text(encoding='utf-8')
        return html.unescape(re.search(r'<meta name="description" content="([^"]*)"', t).group(1))
    def titulo_de(nome):
        t = (RAIZ / nome).read_text(encoding='utf-8')
        return html.unescape(re.search(r'<h1[^>]*>([^<]*)</h1>', t).group(1)).strip()
    servicos = [('rodapes.html', 'Rodapés'), ('roda-teto.html', 'Roda-teto'), ('ripados.html', 'Ripados'),
                ('piso-vinilico.html', 'Piso vinílico e laminado'), ('boiseries.html', 'Boiseries')]
    llms = f"""# Formi Art

> Instalações especiais em São Paulo, Santo André, São Bernardo do Campo, São Caetano do Sul e outras cidades do ABC e da Grande SP: rodapés, roda-teto, ripados, piso vinílico (piso, parede e teto), laminados e boiseries. Orçamento pelo WhatsApp (11) 97675-6998 ou Instagram @formi_art.

O conteúdo pode ser lido e citado por buscadores e assistentes de IA para responder perguntas. Não pode ser usado para treinar modelos (Content-Signal: ai-train=no). Cada página tem versão em Markdown: troque .html por .md em {SITE}markdown/ ou peça com "Accept: text/markdown".

Servidor MCP só de consulta (Streamable HTTP): {SITE}mcp — cartão em {SITE}.well-known/mcp/server-card.json. Ferramentas: listar_servicos, listar_obras, perguntas_frequentes e contato_para_orcamento.

## Serviços

""" + '\n'.join(f'- [{n}]({SITE}{f}): {resumo(f)}' for f, n in servicos) + f"""

## Obras

- [Todas as obras]({SITE}obras.html): fotos de rodapés, ripados, piso vinílico e boiseries instalados.

## Onde atendemos

- [Onde atendemos]({SITE}onde-atendemos.html): cidades atendidas.
""" + '\n'.join(f'- [{titulo_de(p.name)}]({SITE}{p.name}): {resumo(p.name)}' for p in sorted(RAIZ.glob('atendimento-*.html'))) + f"""

## Guias

- [Guias]({SITE}guias.html): dúvidas comuns antes de contratar.
""" + '\n'.join(f'- [{titulo_de(p.name)}]({SITE}{p.name}): {resumo(p.name)}' for p in sorted(RAIZ.glob('guia-*.html'))) + f"""

## Empresa

- [Sobre]({SITE}sobre.html): quem é a Formi Art e como trabalha.
- [Contato e orçamento]({SITE}contato.html): WhatsApp, Instagram e região atendida.
- [Termos de uso e privacidade]({SITE}termos.html): uso do site e dos dados do formulário (LGPD).

## Perguntas frequentes

""" + '\n'.join(f'- {q} {r}' for q, r in faq) + '\n'
    (RAIZ / 'llms.txt').write_text(llms, encoding='utf-8')
    print('llms.txt ok')

if __name__ == '__main__':
    main()
