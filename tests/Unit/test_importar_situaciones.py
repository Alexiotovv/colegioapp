import io
import sys
import tempfile
import unittest
import zipfile
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
import importar_situaciones as importar


class Pagina:
    def __init__(self, texto):
        self.texto = texto

    def extract_text(self):
        return self.texto


class Lector:
    is_encrypted = False

    def __init__(self, _archivo, estado="Requiere Recuperación"):
        self.pages = [
            Pagina("INFORME DE PROGRESO DE LAS COMPETENCIAS DEL ESTUDIANTE - 2025\nDNI: 00123456"),
            Pagina("Situación al finalizar el período lectivo " + estado +
                   "\nCompetencia(s) que no alcanzaron el nivel de logro en las áreas o talleres:\n"
                   "COMUNICACIÓN - MATEMÁTICA -\n INGLÉS\nImportante."),
        ]


class ImportacionTest(unittest.TestCase):
    def test_recuperacion_con_cursos_multilinea_y_dni_con_ceros(self):
        with patch.object(importar, "PdfReader", Lector):
            dato = importar.leer_pdf(b"pdf", "carpeta/libreta.pdf")
        self.assertEqual(dato["dni"], "00123456")
        self.assertEqual(dato["anio"], 2025)
        self.assertEqual(dato["situacion"], "requiere_recuperacion")
        self.assertEqual(dato["cursos"], ["COMUNICACIÓN", "MATEMÁTICA", "INGLÉS"])

    def test_paginacion_no_se_incluye_en_cursos(self):
        for texto in [
            "INGLÉS Página 2 de 3",
            "Página 2 de 3 INGLÉS",
            "INGLÉS\nPÁGINA 12 DE 13",
            "Pagina 2 de 3 INGLÉS",
        ]:
            with self.subTest(texto=texto):
                lector = Lector(io.BytesIO())
                lector.pages[-1] = Pagina(
                    "Situación al finalizar el período lectivo Requiere Recuperación\n"
                    "Competencia(s) que no alcanzaron el nivel de logro en las áreas o talleres:\n"
                    f"COMUNICACIÓN - {texto} - MATEMÁTICA\nImportante."
                )
                with patch.object(importar, "PdfReader", return_value=lector):
                    dato = importar.leer_pdf(b"pdf", "a.pdf")
                self.assertEqual(dato["cursos"], ["COMUNICACIÓN", "INGLÉS", "MATEMÁTICA"])

    def test_otros_estados_y_desconocido(self):
        for texto, esperado in [
            ("Promovido de Grado", "promovido"),
            ("Repite", "repite"),
            ("Permanece en el Grado", "repite"),
            ("PERMANECE\nEN EL GRADO", "repite"),
            ("Pendiente", "no_registrada"),
        ]:
            with self.subTest(texto=texto), patch.object(importar, "PdfReader", lambda archivo: Lector(archivo, texto)):
                self.assertEqual(importar.leer_pdf(b"pdf", "a.pdf")["situacion"], esperado)

    def test_zip_recursivo_notifica_archivo_invalido(self):
        with tempfile.TemporaryDirectory() as carpeta:
            ruta = Path(carpeta) / "libretas.zip"
            with zipfile.ZipFile(ruta, "w") as archivo:
                archivo.writestr("uno/dos/a.pdf", b"bien")
                archivo.writestr("uno/b.pdf", b"mal")
                archivo.writestr("uno/nota.txt", b"ignorar")

            def leer(datos, nombre):
                if datos == b"mal":
                    raise ValueError("PDF inválido")
                return {"archivo": nombre}

            with patch.object(importar, "leer_pdf", leer):
                resultado = importar.importar(ruta)
            self.assertEqual(resultado["resultados"], [{"archivo": "uno/dos/a.pdf"}])
            self.assertEqual(resultado["errores"][0]["archivo"], "uno/b.pdf")

    def test_recuperacion_sin_delimitador_de_cursos_es_error(self):
        lector = Lector(io.BytesIO())
        lector.pages[-1] = Pagina("Situación al finalizar el período lectivo Requiere Recuperación")
        with patch.object(importar, "PdfReader", return_value=lector):
            with self.assertRaises(ValueError):
                importar.leer_pdf(b"pdf", "a.pdf")


if __name__ == "__main__":
    unittest.main()
