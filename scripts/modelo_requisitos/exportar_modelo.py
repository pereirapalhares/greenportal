"""Exporta o modelo de sugestão de requisitos como pesos somáveis (para classes/RequisitoSugestao.php).

Uso: python3 exportar_modelo.py <saida.json> [--sem-crown]
  --sem-crown: tira Crown da base (para a empresa de teste gcrownsim_dbp, exercício cego).
Sempre fora: MODELO, Modelo2 (cópias da Crown) e Arno (simulada).

Pontuação de uma lei c numa unidade (logística):
  z = b + lei[c] + ctx[kind] + tipo[T] + wnum · (3·[max(f,0), f<0, f>0]);   p = 1/(1+e^-z)
  LOCAL: kind = EST | MUN (âmbito da lei), f = freq_local[ambito][c] (ou -1 se o âmbito não tem unidade de referência)
  FEDERAL: kind = FED, f = freq_fed[c] (fração das empresas de referência que têm a lei)
"""
import json, sys, collections, datetime, numpy as np
sys.argv_saida = sys.argv[1]; SEM_CROWN = '--sem-crown' in sys.argv
SEM = set(SEM_CROWN and ['gcrown_dbp'] or []) | {x for a in sys.argv if a.startswith('--sem=') for x in a[6:].split(',')}
sys.argv = ['x']
import modelo as M

GR = dict(M.GRUPO); GR['gcrown_dbp'] = 'Crown'
for x in SEM: GR.pop(x, None)
M.GRUPO.clear(); M.GRUPO.update(GR)
OUT = {k: M.unidades(k) for k in GR}
M.OUTROS.clear(); M.OUTROS.update(OUT)
def _fed_share(u): return sum(1 for c in u['leis'] if int(M.LEIS.get(c, {}).get('CODAMBITO') or -1) == M.FED) / max(len(u['leis']), 1)
# unidades só federais (ex.: Crown Corporativo) não entram no treino das leis locais
TREINO = [u for k in GR for u in OUT[k] if u['leis'] and _fed_share(u) < 0.9]

def decompor(m, kinds, tipos, cands):
    """Pesos por lei (sem contexto), contexto por kind/tipo e coeficientes numéricos."""
    oh, tf, lr = m.oh, m.tf, m.lr
    coef = lr.coef_[0]; b = float(lr.intercept_[0])
    n_oh = len(oh.get_feature_names_out()); n_tf = len(tf.get_feature_names_out())
    names = oh.get_feature_names_out()
    col_kind = np.array([n.startswith('x9_') for n in names]); col_tipo = np.array([n.startswith('x10_') for n in names])
    def ctx(kind, tipo):
        A = oh.transform([M.cat_feats(cands[0], [kind, tipo])]).toarray()[0]
        return float(coef[:n_oh][col_kind] @ A[col_kind]), float(coef[:n_oh][col_tipo] @ A[col_tipo])
    w_kind = {k: ctx(k, 'T?')[0] for k in kinds}
    w_tipo = {t: ctx(kinds[0], t)[1] for t in tipos + ['T__nunca_visto__']}
    # lei: one-hot das colunas da lei (0..8) + texto
    leis_w = {}
    cats = [M.cat_feats(c, [kinds[0], 'T?']) for c in cands]
    A = oh.transform(cats); T = tf.transform([M.texto(c) for c in cands])
    mask_lei = ~(col_kind | col_tipo)
    wl = A[:, np.where(mask_lei)[0]] @ coef[:n_oh][mask_lei] + T @ coef[n_oh:n_oh + n_tf]
    for c, w in zip(cands, np.asarray(wl).ravel()): leis_w[str(c)] = round(float(w), 4)
    return dict(b=round(b, 5), kind={k: round(v, 5) for k, v in w_kind.items()}, tipo={k: round(v, 5) for k, v in w_tipo.items()},
                num=[round(float(x) * 3, 5) for x in coef[n_oh + n_tf:]], lei=leis_w)

# ---------------- validação (deixa um grupo de fora) para os limiares
def validar():
    grupos = sorted(set(GR.values())); out = {}
    ys = []; ps = []
    for g in grupos:
        tr = [u for u in TREINO if GR[u['banco']] != g]; te = [u for u in TREINO if GR[u['banco']] == g]
        Xa = []; ya = []
        for u in tr:
            fr = M.freq_local([v for v in tr if GR[v['banco']] != GR[u['banco']]]); x, yy, _ = M.linhas_local([u], fr); Xa += x; ya += list(yy)
        Xb, yb, _ = M.linhas_local(te, M.freq_local(tr))
        if not Xb: continue
        ps.append(M.Modelo().fit(Xa, np.array(ya)).proba(Xb)); ys.append(yb)
    y = np.concatenate(ys); p = np.concatenate(ps)
    out['LOCAL'] = max((M.metr(y, p, t)['f1'], round(float(t), 3)) for t in np.arange(0.1, 0.9, 0.025))
    E = M.empresas_fed(); ys = []; ps = []
    for g in grupos:
        tr = [e for e in E if GR[e['banco']] != g]; te = [e for e in E if GR[e['banco']] == g]
        Xa = []; ya = []
        for e in tr:
            x, yy = M.fed_emp_linhas([e], [r for r in tr if GR[r['banco']] != GR[e['banco']]] or [r for r in tr if r is not e]); Xa += x; ya += list(yy)
        Xb, yb = M.fed_emp_linhas(te, tr)
        ps.append(M.Modelo().fit(Xa, np.array(ya)).proba(Xb)); ys.append(yb)
    y = np.concatenate(ys); p = np.concatenate(ps)
    out['FEDERAL'] = max((M.metr(y, p, t)['f1'], round(float(t), 3)) for t in np.arange(0.1, 0.9, 0.025))
    return out
LIM = {'LOCAL': 0.45, 'FEDERAL': 0.275}
if SEM:
    v = validar(); print('validação', v); LIM = {'LOCAL': v['LOCAL'][1], 'FEDERAL': v['FEDERAL'][1]}

# ---------------- LOCAL
Xtr = []; ytr = []
for u in TREINO:
    fr = M.freq_local([v for v in TREINO if GR[v['banco']] != GR[u['banco']]])
    x, yy, _ = M.linhas_local([u], fr); Xtr += x; ytr += list(yy)
mloc = M.Modelo().fit(Xtr, np.array(ytr))
loc_cands = [c for c, l in M.LEIS.items() if M.AMB.get(int(l['CODAMBITO'] or -1), '').startswith(('Estadual', 'Municipal'))]
tipos = sorted({'T' + M.norm(t)[:12] for *_, t, _f in Xtr})
LOC = decompor(mloc, ['EST', 'MUN'], tipos, loc_cands)
# verificação: decomposição = predição
import random; random.seed(2)
amostra = random.sample(Xtr, 200)
p1 = mloc.proba(amostra)
def z_loc(c, kind, t, f):
    num = [max(f, 0), 1.0 if f < 0 else 0.0, 1.0 if f > 0 else 0.0]
    tk = 'T' + M.norm(t)[:12]
    return LOC['b'] + LOC['lei'][str(c)] + LOC['kind'][kind] + LOC['tipo'].get(tk, LOC['tipo']['T__nunca_visto__']) + sum(a * b for a, b in zip(LOC['num'], num))
p2 = np.array([1 / (1 + np.exp(-z_loc(*r))) for r in amostra])
print('LOCAL diferença máx decomposição', float(np.abs(p1 - p2).max()))

# ---------------- FEDERAL (nível empresa)
E = M.empresas_fed(); Xf = []; yf = []
for e in E:
    x, yy = M.fed_emp_linhas([e], [r for r in E if GR[r['banco']] != GR[e['banco']]]); Xf += x; yf += list(yy)
mfed = M.Modelo().fit(Xf, np.array(yf))
FEDW = decompor(mfed, ['FED'], ['Tfabrica', 'Toutro'], list(M.CAT[M.FED]))
am = random.sample(Xf, 200); q1 = mfed.proba(am)
q2 = np.array([1 / (1 + np.exp(-(FEDW['b'] + FEDW['lei'][str(c)] + FEDW['kind']['FED'] + FEDW['tipo'].get('T' + M.norm(t)[:12], FEDW['tipo']['T__nunca_visto__'])
                                 + sum(a * b for a, b in zip(FEDW['num'], [max(f, 0), 0.0, 1.0 if f > 0 else 0.0]))))) for c, k, t, f in am])
print('FEDERAL diferença máx decomposição', float(np.abs(q1 - q2).max()))

fr_loc = M.freq_local(TREINO)
has = collections.Counter(c for e in E for c in e['leis'])
saida = {
    'versao': datetime.date.today().isoformat() + (''.join('-sem-' + x.replace('_dbp', '').lstrip('g') for x in sorted(SEM))),
    'base': sorted(GR), 'fora': ['gmodelo_dbp', 'gmodelo2_dbp', 'garno_dbp'] + sorted(SEM),
    'limiar': LIM, 'faixas': {'ALTA': 0.80, 'MEDIA': 0.60},
    'perfil': {'RES_prob': 0.75, 'prefixo_social': 'RES', 'prefixo_abnt': 'NTL'},
    'ambito_federal': M.FED,
    'LOCAL': LOC, 'FEDERAL': FEDW,
    'ambito_lei': {str(c): int(M.LEIS[c]['CODAMBITO'] or -1) for c in loc_cands},
    'prefixo_lei': {str(c): M.prefixo(l['CODIGO']) for c, l in M.LEIS.items() if M.prefixo(l['CODIGO']) in ('RES', 'NTL')},
    'freq_local': {str(a): {str(c): round(v, 4) for c, v in d.items()} for a, d in fr_loc.items()},
    'freq_fed': {str(c): round(n / len(E), 4) for c, n in has.items()},
    'empresas_ref_fed': len(E),
}
json.dump(saida, open(sys.argv_saida, 'w'), ensure_ascii=False, separators=(',', ':'))
print('gravado', sys.argv_saida, 'leis LOCAL', len(LOC['lei']), 'FEDERAL', len(FEDW['lei']), 'base', saida['base'])
