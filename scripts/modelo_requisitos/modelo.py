"""Sugestão de requisitos legais por 'unidades parecidas' + atributos da lei (exercício Crown, 11/12/2026).

Treino: requisitos das outras empresas (Atlas, Goodyear, Luxottica). Fora: Crown, MODELO, Modelo2 (cópias da Crown) e Arno (simulada).
Duas tarefas:
  LOCAL   — leis estaduais/municipais do catálogo no estado/cidade da unidade: entra ou não?
  FEDERAL — leis federais do catálogo: entra ou não no conjunto federal da empresa?
Validação: deixa um grupo de fora (Atlas / Goodyear / Luxottica), treina nos outros e mede; o limiar sai daí.
"""
import json, re, sys, collections, unicodedata
import numpy as np
from scipy import sparse
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.preprocessing import OneHotEncoder
from sklearn.linear_model import LogisticRegression

b = json.load(open('base.json'))
AMB = {int(a['CODAMBITO']): a['DSCAMBITO'] for a in b['catalogo']['ambitos']}
LEIS = {int(l['CODLEGISLACAO']): l for l in b['catalogo']['legislacao']}
UFN = {'AC': 'Acre', 'AL': 'Alagoas', 'AP': 'Amapá', 'AM': 'Amazonas', 'BA': 'Bahia', 'CE': 'Ceará', 'DF': 'Distrito Federal', 'ES': 'Espírito Santo',
       'GO': 'Goiás', 'MA': 'Maranhão', 'MT': 'Mato Grosso', 'MS': 'Mato Grosso do Sul', 'MG': 'Minas Gerais', 'PA': 'Pará', 'PB': 'Paraíba', 'PR': 'Paraná',
       'PE': 'Pernambuco', 'PI': 'Piauí', 'RJ': 'Rio de Janeiro', 'RN': 'Rio Grande do Norte', 'RS': 'Rio Grande do Sul', 'RO': 'Rondônia', 'RR': 'Roraima',
       'SC': 'Santa Catarina', 'SP': 'São Paulo', 'SE': 'Sergipe', 'TO': 'Tocantins'}
def norm(s): return unicodedata.normalize('NFKD', str(s or '')).encode('ascii', 'ignore').decode().lower().strip()
AMBN = {norm(v): k for k, v in AMB.items()}
FED = next(k for k, v in AMB.items() if v == 'Federal')
CAT = collections.defaultdict(list)
for c, l in LEIS.items(): CAT[int(l['CODAMBITO'] or -1)].append(c)

GRUPO = {'gatlas_dbp': 'Atlas', 'gganchieta_dbp': 'Goodyear', 'ggdamericana_dbp': 'Goodyear', 'gluxottica_dbp': 'Luxottica', 'gluxotticasumare_dbp': 'Luxottica'}

def unidades(banco):
    e = b['empresas'][banco]; by = collections.defaultdict(set)
    for r in e['requisitos']: by[int(r['CODUNIDADE'])].add(int(r['CODLEGISLACAO']))
    out = []
    for u in e['unidades']:
        cu = int(u['CODUNIDADE']); ls = by.get(cu, set())
        uf = (u.get('UF') or '').strip().upper(); cid = (u.get('CIDADE') or '').strip()
        est = AMBN.get(norm('Estadual - ' + UFN.get(uf, '#'))); mun = AMBN.get(norm('Municipal - ' + cid)) if cid else None
        out.append(dict(banco=banco, cod=cu, nome=u['DSCUNIDADE'], uf=uf, cidade=cid, est=est, mun=mun, tipo=(u.get('TIPO_UNIDADE') or ''), leis=ls))
    return out

def prefixo(cod): m = re.match(r'[A-Za-z]+', str(cod or '')); return (m.group(0).upper() if m else '?')
def situ(l): return norm(l.get('SITUACAO_DA_LEI')) or 'vazio'
def ano(l):
    try: a = int(str(l.get('ANO') or '0')[:4])
    except ValueError: a = 0
    return 'a?' if a < 1900 else ('a<1990' if a < 1990 else 'a' + str(a // 5 * 5))
def cat_feats(c, extra):
    l = LEIS[c]
    return [prefixo(l['CODIGO']), str(l.get('CODTIPO')), 'MA' + str(l.get('MEIO_AMBIENTE')), 'SE' + str(l.get('SEGURANCA')), 'QU' + str(l.get('QUALIDADE')),
            'RE' + str(l.get('RESPOSABILIDADE')), situ(l), ano(l), 'up' + str(l.get('DATA_ATUALIZACAO') or '')[:4]] + extra
def texto(c): l = LEIS[c]; return norm(l.get('PADRAO'))

# ---------------------------------------------------------------- linhas de treino / predição
def linhas_local(us, freq_por_amb):
    """us: unidades (com est/mun). freq_por_amb[amb][lei] = fração das unidades de referência do âmbito que têm a lei (outros grupos)."""
    X = []; y = []; meta = []
    for u in us:
        for a, kind in ((u['est'], 'EST'), (u['mun'], 'MUN')):
            if not a: continue
            fr = freq_por_amb.get(a)
            for c in CAT[a]:
                f = fr.get(c, 0.0) if fr is not None else -1
                X.append((c, kind, u['tipo'], f)); y.append(1 if c in u['leis'] else 0); meta.append((u['banco'], u['cod'], c))
    return X, np.array(y), meta

def freq_local(refs):
    """Frequência de cada lei estadual/municipal entre as unidades de referência que estão no mesmo âmbito."""
    tot = collections.Counter(); has = collections.defaultdict(collections.Counter)
    for u in refs:
        for a in (u['est'], u['mun']):
            if not a: continue
            tot[a] += 1
            for c in u['leis']:
                if int(LEIS.get(c, {}).get('CODAMBITO') or -1) == a: has[a][c] += 1
    return {a: {c: n / tot[a] for c, n in has[a].items()} for a in tot}

def freq_fed(refs):
    rs = [u for u in refs if any(int(LEIS.get(c, {}).get('CODAMBITO') or -1) == FED for c in u['leis'])]
    has = collections.Counter()
    for u in rs:
        for c in u['leis']:
            if int(LEIS.get(c, {}).get('CODAMBITO') or -1) == FED: has[c] += 1
    return {c: n / len(rs) for c, n in has.items()} if rs else {}, len(rs)

class Modelo:
    def __init__(self):
        self.oh = OneHotEncoder(handle_unknown='ignore', min_frequency=5)
        self.tf = TfidfVectorizer(min_df=5, max_features=20000, ngram_range=(1, 2), sublinear_tf=True)
        self.lr = LogisticRegression(C=0.5, max_iter=2000, class_weight=None)
    def _m(self, X, fit=False):
        cats = [cat_feats(c, [kind, 'T' + norm(t)[:12]]) for c, kind, t, f in X]
        txt = [texto(c) for c, *_ in X]
        num = np.array([[max(f, 0), 1.0 if f < 0 else 0.0, 1.0 if f > 0 else 0.0] for *_, f in X])
        if fit: A = self.oh.fit_transform(cats); T = self.tf.fit_transform(txt)
        else: A = self.oh.transform(cats); T = self.tf.transform(txt)
        return sparse.hstack([A, T, sparse.csr_matrix(num * 3)]).tocsr()
    def fit(self, X, y): self.lr.fit(self._m(X, True), y); return self
    def proba(self, X): return self.lr.predict_proba(self._m(X))[:, 1]

def metr(y, p, t):
    pr = p >= t; tp = int((pr & (y == 1)).sum()); fp = int((pr & (y == 0)).sum()); fn = int((~pr & (y == 1)).sum())
    P = tp / (tp + fp) if tp + fp else 0; R = tp / (tp + fn) if tp + fn else 0; F = 2 * P * R / (P + R) if P + R else 0
    return dict(tp=tp, fp=fp, fn=fn, precisao=round(P, 3), cobertura=round(R, 3), f1=round(F, 3))

OUTROS = {k: unidades(k) for k in GRUPO}
TREINO = [u for k in GRUPO for u in OUTROS[k] if u['leis']]

def fed_linhas(us_alvo, refs):
    fr, n = freq_fed(refs); X = []; y = []; meta = []
    for u in us_alvo:
        for c in CAT[FED]:
            X.append((c, 'FED', u['tipo'], fr.get(c, 0.0))); y.append(1 if c in u['leis'] else 0); meta.append((u['banco'], u['cod'], c))
    return X, np.array(y), meta

if __name__ == '__main__':
    res = {'validacao': {}}
    grupos = sorted(set(GRUPO.values()))
    # -------- validação (deixa um grupo de fora)
    for tarefa in ('LOCAL', 'FEDERAL'):
        ys = []; ps = []
        for g in grupos:
            tr = [u for u in TREINO if GRUPO[u['banco']] != g]; te = [u for u in TREINO if GRUPO[u['banco']] == g]
            if tarefa == 'LOCAL':
                # no treino, a frequência de cada unidade vem das OUTRAS unidades de referência (sem ela mesma)
                Xtr = []; ytr = []
                for u in tr:
                    fr = freq_local([v for v in tr if v is not u and v['banco'] != u['banco']])
                    x, yy, _ = linhas_local([u], fr); Xtr += x; ytr += list(yy)
                Xte, yte, _ = linhas_local(te, freq_local(tr))
            else:
                tr_f = [u for u in tr if any(int(LEIS.get(c, {}).get('CODAMBITO') or -1) == FED for c in u['leis'])]
                te_f = [u for u in te if any(int(LEIS.get(c, {}).get('CODAMBITO') or -1) == FED for c in u['leis'])]
                Xtr = []; ytr = []
                for u in tr_f:
                    x, yy, _ = fed_linhas([u], [v for v in tr_f if v['banco'] != u['banco']]); Xtr += x; ytr += list(yy)
                Xte, yte, _ = fed_linhas(te_f, tr_f)
            if not Xte or len(set(ytr)) < 2: continue
            m = Modelo().fit(Xtr, np.array(ytr)); p = m.proba(Xte)
            ys.append(yte); ps.append(p)
            res['validacao'][f'{tarefa}-{g}'] = {str(t): metr(yte, p, t) for t in (0.3, 0.4, 0.5)}
        y = np.concatenate(ys); p = np.concatenate(ps)
        melhor = max((metr(y, p, t)['f1'], t) for t in np.arange(0.1, 0.9, 0.025))
        res['validacao'][tarefa] = {'limiar': round(float(melhor[1]), 3), **metr(y, p, melhor[1])}
    json.dump(res, open('validacao.json', 'w'), ensure_ascii=False, indent=1)
    print(json.dumps({k: v for k, v in res['validacao'].items() if k in ('LOCAL', 'FEDERAL')}, ensure_ascii=False, indent=1))
    for k, v in res['validacao'].items():
        if '-' in k: print(k, v['0.4'])

# ---------------------------------------------------------------- FEDERAL no nível da empresa (como a Crown: um conjunto federal)
def empresas_fed():
    out = []
    for k in GRUPO:
        ls = set(c for u in OUTROS[k] for c in u['leis'] if int(LEIS.get(c, {}).get('CODAMBITO') or -1) == FED)
        tipo = 'Fábrica' if any(u['tipo'] == 'Fábrica' for u in OUTROS[k] if u['leis']) else 'Outro'
        out.append(dict(banco=k, cod=0, tipo=tipo, leis=ls))
    return out

def fed_emp_linhas(alvos, refs):
    has = collections.Counter(c for r in refs for c in r['leis']); n = max(len(refs), 1)
    X = []; y = []
    for a in alvos:
        for c in CAT[FED]:
            X.append((c, 'FED', a['tipo'], has[c] / n)); y.append(1 if c in a['leis'] else 0)
    return X, np.array(y)

def validar_fed_empresa():
    E = empresas_fed(); ys = []; ps = []; det = {}
    for g in sorted(set(GRUPO.values())):
        tr = [e for e in E if GRUPO[e['banco']] != g]; te = [e for e in E if GRUPO[e['banco']] == g]
        Xtr = []; ytr = []
        for e in tr:
            x, yy = fed_emp_linhas([e], [r for r in tr if GRUPO[r['banco']] != GRUPO[e['banco']]] or [r for r in tr if r is not e]); Xtr += x; ytr += list(yy)
        Xte, yte = fed_emp_linhas(te, tr)
        p = Modelo().fit(Xtr, np.array(ytr)).proba(Xte); ys.append(yte); ps.append(p); det[g] = metr(yte, p, 0.4)
    y = np.concatenate(ys); p = np.concatenate(ps)
    melhor = max((metr(y, p, t)['f1'], t) for t in np.arange(0.1, 0.9, 0.025))
    return {'limiar': round(float(melhor[1]), 3), **metr(y, p, melhor[1]), 'por_grupo_0.4': det,
            'tamanhos': {e['banco']: len(e['leis']) for e in E}}
