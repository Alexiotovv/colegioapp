import io
import json
import re
import sys
import unicodedata
import zipfile

from pypdf import PdfReader

MAX_PDFS = 1000
MAX_PDF_BYTES = 10 * 1024 * 1024
MAX_TOTAL_BYTES = 200 * 1024 * 1024


def normalizar(texto):
    return "".join(c for c in unicodedata.normalize("NFKD", texto) if not unicodedata.combining(c)).lower()


def leer_pdf(datos, nombre):
    lector = PdfReader(io.BytesIO(datos))
    if lector.is_encrypted or not lector.pages or len(lector.pages) > 100:
        raise ValueError("PDF cifrado, vacío o con más de 100 páginas")
    primera = lector.pages[0].extract_text() or ""
    dni = re.search(r"\bDNI\s*:\s*(\d{8})\b", primera, re.I)
    anio = re.search(r"INFORME DE PROGRESO.*?[-–]\s*(20\d{2})\b", primera, re.I)
    if not dni or not anio:
        raise ValueError("No se encontró el DNI o año lectivo en la primera página")

    texto = "\n".join((pagina.extract_text() or "") for pagina in lector.pages[max(0, len(lector.pages) - 2):])
    titulo = re.search(r"situaci[oó]n\s+al\s+finalizar\s+el\s+per[ií]odo\s+lectivo", texto, re.I)
    if not titulo:
        raise ValueError("No se encontró el cuadro de situación final")
    posterior = texto[titulo.end():]
    encabezado = normalizar(posterior[:250])
    if re.search(r"requiere\s+recuperacion", encabezado):
        situacion = "requiere_recuperacion"
    elif re.search(r"promovido\s+de\s+grado", encabezado):
        situacion = "promovido"
    elif re.search(r"\brepite\b|\bpermanece\s+en\s+el\s+grado\b", encabezado):
        situacion = "repite"
    else:
        situacion = "no_registrada"
    cursos = []
    if situacion == "requiere_recuperacion":
        inicio = re.search(r"competencia\(s\).*?[:：]", posterior, re.I | re.S)
        if not inicio:
            raise ValueError("No se encontró el encabezado de cursos de recuperación")
        resto = posterior[inicio.end():]
        fin = re.search(r"\bImportante\s*\.|Firma del Docente|Fecha de Emisi[oó]n", resto, re.I)
        if not fin:
            raise ValueError("No se encontró el final del cuadro de cursos")
        texto_cursos = re.sub(r"\bp[aá]gina\s+\d+\s+de\s+\d+\b", " ", resto[:fin.start()], flags=re.I)
        cursos = [re.sub(r"\s+", " ", c).strip() for c in texto_cursos.split("-")]
        cursos = [c for c in cursos if c]
        if not cursos:
            raise ValueError("La situación requiere recuperación, pero no se encontraron cursos")
    return {"dni": dni.group(1), "anio": int(anio.group(1)), "situacion": situacion,
            "cursos": cursos, "archivo": nombre}


def importar(ruta):
    resultados, errores = [], []
    with zipfile.ZipFile(ruta) as archivo:
        pdfs = [x for x in archivo.infolist() if not x.is_dir() and x.filename.lower().endswith(".pdf")]
        if not pdfs or len(pdfs) > MAX_PDFS:
            raise ValueError("El ZIP debe contener entre 1 y 1000 archivos PDF")
        if sum(x.file_size for x in pdfs) > MAX_TOTAL_BYTES:
            raise ValueError("Los PDF descomprimidos exceden 200 MB")
        for pdf in pdfs:
            try:
                if len(pdf.filename) > 1024:
                    raise ValueError("La ruta del PDF supera 1024 caracteres")
                if pdf.file_size > MAX_PDF_BYTES:
                    raise ValueError("El PDF excede 10 MB")
                resultados.append(leer_pdf(archivo.read(pdf), pdf.filename))
            except Exception as exc:
                errores.append({"archivo": pdf.filename, "error": str(exc)})
    return {"resultados": resultados, "errores": errores}


if __name__ == "__main__":
    try:
        print(json.dumps(importar(sys.argv[1]), ensure_ascii=True))
    except (OSError, ValueError, zipfile.BadZipFile) as exc:
        print(str(exc), file=sys.stderr)
        sys.exit(1)
