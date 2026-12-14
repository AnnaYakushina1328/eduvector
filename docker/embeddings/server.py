import hashlib, json, os, sqlite3, zipfile
from pathlib import Path
from functools import lru_cache
from threading import Lock
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel
from defusedxml.ElementTree import fromstring
app = FastAPI()
MODEL = 'intfloat/multilingual-e5-small'
lock = Lock()

@lru_cache(maxsize=1)
def model():
    from transformers import AutoTokenizer, AutoModel
    import torch
    torch.set_num_threads(2)
    tok = AutoTokenizer.from_pretrained(MODEL)
    net = AutoModel.from_pretrained(MODEL, use_safetensors=True).eval()
    return tok, net

class Batch(BaseModel):
    texts: list[str]

@app.get('/health')
def health():
    return {'model': MODEL, 'loaded': model.cache_info().currsize > 0}

@app.post('/embed')
def embed(batch: Batch):
    if len(batch.texts)>160 or any(len(t)>24000 for t in batch.texts):
        raise HTTPException(422, 'Batch too large')
    import torch
    with lock, sqlite3.connect('/models/vectors.sqlite') as db:
        tok, net = model()
        revision = str(net.config._commit_hash or 'local')
        db.execute('CREATE TABLE IF NOT EXISTS vectors (key TEXT PRIMARY KEY, vector TEXT NOT NULL)')
        result=[]; missing={}
        for t in batch.texts:
            key=hashlib.sha256((MODEL+revision+'chunk-v1'+t).encode()).hexdigest()
            row=db.execute('SELECT vector FROM vectors WHERE key=?',(key,)).fetchone()
            result.append((key,json.loads(row[0]) if row else None))
            if not row: missing[key]=t
        for key,t in missing.items():
            ids=tok.encode(t,add_special_tokens=False)[:3600]
            chunks=[tok.decode(ids[i:i+400],skip_special_tokens=True) for i in range(0,len(ids),400)] or ['']
            inputs=tok(['query: '+c for c in chunks],padding=True,truncation=True,max_length=512,return_tensors='pt')
            with torch.inference_mode():
                hidden=net(**inputs).last_hidden_state
                mask=inputs['attention_mask'].unsqueeze(-1)
                pooled=(hidden*mask).sum(1)/mask.sum(1).clamp(min=1)
                v=torch.nn.functional.normalize(pooled,dim=1).mean(0)
                v=torch.nn.functional.normalize(v,dim=0).tolist()
            db.execute('INSERT OR REPLACE INTO vectors VALUES (?,?)',(key,json.dumps(v)))
        return {'model':MODEL,'revision':revision,'vectors':[v if v is not None else json.loads(db.execute('SELECT vector FROM vectors WHERE key=?',(key,)).fetchone()[0]) for key,v in result]}

class Files(BaseModel):
    paths: list[str]

@app.post('/extract')
def extract(req: Files):
    if len(req.paths)>160: raise HTTPException(422,'Too many files')
    root=Path('/learning').resolve(); result={}
    for name in req.paths:
        try:
            p=(root/name).resolve()
            if not p.is_relative_to(root) or not p.is_file() or p.stat().st_size>5_000_000: continue
            ext=p.suffix.lower(); text=''
            if ext=='.pdf':
                from pypdf import PdfReader
                text='\n'.join(page.extract_text() or '' for page in PdfReader(p).pages[:20])
            elif ext=='.docx':
                with zipfile.ZipFile(p) as z:
                    info=z.getinfo('word/document.xml')
                    if info.file_size>5_000_000: continue
                    text=' '.join(fromstring(z.read(info)).itertext())
            elif ext=='.ipynb':
                text='\n'.join(''.join(c.get('source',[])) for c in json.loads(p.read_text(encoding='utf-8')).get('cells',[]) if c.get('cell_type') in ('markdown','code'))
            elif ext in ('.md','.txt','.csv','.sql','.py','.js','.php','.html','.css','.json'):
                text=p.read_text(encoding='utf-8')
            result[name]=text[:12000]
        except Exception:
            continue
    return {'texts':result}
