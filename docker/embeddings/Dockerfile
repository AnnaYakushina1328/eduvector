FROM python:3.12-slim
WORKDIR /app
RUN pip install --no-cache-dir torch==2.6.0 --index-url https://download.pytorch.org/whl/cpu && pip install --no-cache-dir transformers==4.51.3 fastapi==0.115.12 uvicorn==0.34.2 sentencepiece==0.2.0 pypdf==5.4.0 defusedxml==0.7.1
COPY server.py /app/server.py
ENV HF_HOME=/models/hf TOKENIZERS_PARALLELISM=false OMP_NUM_THREADS=2
CMD ["uvicorn","server:app","--host","0.0.0.0","--port","8080"]
