import os
import openpyxl
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation


def make_styles():
    thin_side = Side(border_style="thin", color="D6D0C4")
    return {
        "header_pine": PatternFill(start_color="1B4332", end_color="1B4332", fill_type="solid"),
        "header_night": PatternFill(start_color="201E1B", end_color="201E1B", fill_type="solid"),
        "zebra_warm": PatternFill(start_color="F2EFE9", end_color="F2EFE9", fill_type="solid"),
        "zebra_mint": PatternFill(start_color="F0FDFA", end_color="F0FDFA", fill_type="solid"),
        "font_title": Font(name="Arial", size=14, bold=True, color="1B4332"),
        "font_header": Font(name="Arial", size=11, bold=True, color="FFFFFF"),
        "font_normal": Font(name="Arial", size=10, color="1C1917"),
        "font_italic": Font(name="Arial", size=9, italic=True, color="57534E"),
        "border": Border(left=thin_side, right=thin_side, top=thin_side, bottom=thin_side),
        "align_center": Alignment(horizontal="center", vertical="center", wrap_text=True),
        "align_top_left": Alignment(horizontal="left", vertical="top", wrap_text=True),
        "align_left": Alignment(horizontal="left", vertical="center", wrap_text=True),
    }


def apply_sheet_table(
    ws,
    title,
    subtitle,
    headers,
    rows,
    col_widths,
    center_cols,
    header_fill_key,
    zebra_fill_key,
    styles,
    format_dropdown_col_letter=None,
):
    ws.views.sheetView[0].showGridLines = True
    ws["A1"] = title
    ws["A1"].font = styles["font_title"]
    ws["A2"] = subtitle
    ws["A2"].font = styles["font_italic"]

    ws.row_dimensions[4].height = 30
    for col_idx, header in enumerate(headers, 1):
        cell = ws.cell(row=4, column=col_idx, value=header)
        cell.font = styles["font_header"]
        cell.fill = styles[header_fill_key]
        cell.alignment = styles["align_center"]
        cell.border = styles["border"]

    for row_idx, row_data in enumerate(rows, 5):
        ws.row_dimensions[row_idx].height = 46
        is_even = row_idx % 2 == 0
        for col_idx, val in enumerate(row_data, 1):
            cell = ws.cell(row=row_idx, column=col_idx, value=val)
            cell.font = styles["font_normal"]
            cell.border = styles["border"]
            cell.alignment = styles["align_center"] if col_idx in center_cols else styles["align_top_left"]
            if is_even:
                cell.fill = styles[zebra_fill_key]

    for col_idx, width in enumerate(col_widths, 1):
        ws.column_dimensions[get_column_letter(col_idx)].width = width

    ws.freeze_panes = "A5"

    if format_dropdown_col_letter:
        dv = DataValidation(
            type="list",
            formula1='"Pilihan Ganda,Skala Likert"',
            allow_blank=True,
        )
        dv.promptTitle = "Bentuk Soal"
        dv.prompt = "Pilih Pilihan Ganda atau Skala Likert."
        dv.errorTitle = "Bentuk Soal Tidak Valid"
        dv.error = "Isi kolom ini dengan Pilihan Ganda atau Skala Likert."
        ws.add_data_validation(dv)
        dv.add(f"{format_dropdown_col_letter}5:{format_dropdown_col_letter}200")


def build_pretest_template(output_dir, styles):
    wb = openpyxl.Workbook()

    ws1 = wb.active
    ws1.title = "1. Bank Soal Pre-Test"

    headers_pretest = [
        "No.",
        "Nomor Modul Target*",
        "Bentuk Soal*",
        "Teks Pertanyaan*",
        "Pilihan A*",
        "Pilihan B*",
        "Pilihan C",
        "Pilihan D",
        "Pilihan E",
        "Pilihan F",
        "Kunci Jawaban (Khusus PG)",
        "Bobot Poin Likert (0-5)",
        "Pembahasan Ilmiah (Opsional)",
    ]

    sample_pretest = [
        (
            1,
            1,
            "Pilihan Ganda",
            "Arah membasuh area organ kewanitaan yang dianjurkan setelah buang air kecil maupun besar adalah...",
            "Dari belakang (anus) ke depan (vagina)",
            "Dari depan (vagina) ke belakang (anus)",
            "Bebas dari arah mana saja asalkan memakai sabun antiseptik wangi",
            "Cukup dibilas air tanpa memperhatikan arah basuhan",
            "",
            "",
            "B",
            "",
            "Membasuh dari arah depan ke belakang mencegah perpindahan bakteri saluran cerna seperti Escherichia coli menuju vagina dan uretra.",
        ),
        (
            2,
            1,
            "Skala Likert",
            "Seberapa rutin Anda mengganti pembalut setiap 4 sampai 6 jam ketika sedang menstruasi?",
            "Tidak Pernah",
            "Sangat Jarang",
            "Jarang",
            "Cukup Sering",
            "Sering",
            "Selalu",
            "",
            "0, 1, 2, 3, 4, 5",
            "Instrumen perilaku kebersihan menstruasi dengan rentang poin 0 sampai 5.",
        ),
        (
            3,
            2,
            "Pilihan Ganda",
            "Respons komunikasi asertif ketika pasangan meminta hal yang melanggar batasan pribadi Anda adalah...",
            "Diam saja agar tidak memicu pertengkaran",
            "Menyampaikan penolakan secara tegas, tenang, dan jelas alasan batasannya",
            "Mengikuti keinginan pasangan demi menjaga hubungan",
            "Membalas dengan makian di media sosial",
            "",
            "",
            "B",
            "",
            "Komunikasi asertif menyatakan batasan diri secara jujur dan tegas tanpa merendahkan pihak lain.",
        ),
        (
            4,
            3,
            "Skala Likert",
            "Menurut saya, pemeriksaan kesehatan reproduksi ke tenaga medis hanya diperlukan bagi orang yang sudah menikah.",
            "Sangat Setuju",
            "Setuju",
            "Ragu-ragu",
            "Tidak Setuju",
            "Sangat Tidak Setuju",
            "",
            "",
            "1, 2, 3, 4, 5",
            "Contoh pernyataan terbalik (unfavorable): ketidaksetujuan mendapat bobot poin tertinggi.",
        ),
    ]

    apply_sheet_table(
        ws=ws1,
        title="FORMAT UNGGAH SOAL PRE-TEST SIKERA (BERDASARKAN MODUL)",
        subtitle="Panduan: Isi baris soal mulai baris ke-5. Satu berkas dapat memuat soal Pilihan Ganda dan Skala Likert untuk beberapa modul sekaligus. Ubah atau hapus baris contoh sebelum mengunggah.",
        headers=headers_pretest,
        rows=sample_pretest,
        col_widths=[8, 20, 18, 44, 24, 24, 24, 24, 22, 22, 24, 24, 44],
        center_cols={1, 2, 3, 11, 12},
        header_fill_key="header_pine",
        zebra_fill_key="zebra_mint",
        styles=styles,
        format_dropdown_col_letter="C",
    )

    ws2 = wb.create_sheet(title="2. Petunjuk & Ketentuan")
    guide_headers = [
        "Kolom",
        "Status",
        "Format Nilai yang Diterima",
        "Keterangan Pengisian",
    ]
    guide_rows = [
        ("No.", "Opsional", "Angka urut (1, 2, 3, ...)", "Penanda urutan baris pada lembar kerja agar mudah diperiksa."),
        ("Nomor Modul Target*", "Wajib", "Angka bulat modul aktif (misal: 1, 2, 3, 4)", "Harus sesuai dengan nomor modul yang sudah terdaftar pada menu Kelola Modul."),
        ("Bentuk Soal*", "Wajib", "Pilihan Ganda atau Skala Likert", "Gunakan dropdown atau tulis Pilihan Ganda / Skala Likert. Nilai kosong otomatis dianggap Pilihan Ganda kecuali Bobot Poin Likert diisi."),
        ("Teks Pertanyaan*", "Wajib", "Teks (maksimal 2000 karakter)", "Pertanyaan atau pernyataan evaluasi yang akan ditampilkan kepada mahasiswa."),
        ("Pilihan A* sampai Pilihan F", "Minimal 2 opsi (A dan B wajib)", "Teks (maksimal 1000 karakter per opsi)", "Biarkan kolom opsi yang tidak dipakai kosong. Anda dapat menambah kolom Pilihan G sampai Pilihan Z di sebelah kanan bila membutuhkan opsi lebih banyak."),
        ("Kunci Jawaban (Khusus PG)", "Wajib untuk Pilihan Ganda", "Satu huruf opsi terisi (A, B, C, ...)", "Kosongkan untuk Skala Likert. Huruf kunci harus merujuk pada pilihan yang memiliki teks."),
        ("Bobot Poin Likert (0-5)", "Wajib untuk Skala Likert", "Daftar angka bulat 0 sampai 5 dipisah koma (misal: 0, 1, 2, 3, 4, 5 atau 5, 4, 3, 2, 1)", "Kosongkan untuk Pilihan Ganda. Jumlah angka harus sama dengan jumlah pilihan terisi, dan minimal satu pilihan bernilai lebih dari 0. Format berlabel seperti A=0, B=1, C=2 juga diterima."),
        ("Pembahasan Ilmiah (Opsional)", "Opsional", "Teks (maksimal 2000 karakter)", "Catatan ilmiah atau keterangan instrumen untuk referensi pengelola riset."),
        ("Sinkronisasi Soal Duplikat", "Informasi Sistem", "Upsert otomatis per modul", "Bila teks pertanyaan sama sudah ada pada modul target dan opsi perbarui aktif, soal diperbarui di tempat tanpa mengubah ID soal sehingga riwayat jawaban responden tetap terjaga."),
    ]
    apply_sheet_table(
        ws=ws2,
        title="PETUNJUK PENGISIAN TEMPLATE SOAL PRE-TEST SIKERA",
        subtitle="Baca ketentuan berikut sebelum mengisi dan mengunggah berkas soal Pre-Test ke sistem SIKERA.",
        headers=guide_headers,
        rows=guide_rows,
        col_widths=[28, 22, 38, 60],
        center_cols={2},
        header_fill_key="header_night",
        zebra_fill_key="zebra_warm",
        styles=styles,
    )

    output_file = os.path.join(output_dir, "format_soal_pretest_sikera.xlsx")
    wb.save(output_file)
    print(f"Generated Pre-Test template: {output_file}")


def build_posttest_template(output_dir, styles):
    wb = openpyxl.Workbook()

    ws1 = wb.active
    ws1.title = "1. Bank Soal Post-Test"

    headers_posttest = [
        "No.",
        "Bentuk Soal*",
        "Teks Pertanyaan*",
        "Pilihan A*",
        "Pilihan B*",
        "Pilihan C",
        "Pilihan D",
        "Pilihan E",
        "Pilihan F",
        "Kunci Jawaban (Khusus PG)",
        "Bobot Poin Likert (0-5)",
        "Pembahasan Ilmiah (Opsional)",
    ]

    sample_posttest = [
        (
            1,
            "Pilihan Ganda",
            "Menurut kriteria FIGO, rentang durasi siklus menstruasi normal pada remaja dan perempuan dewasa adalah...",
            "10 sampai 17 hari",
            "21 sampai 35 hari",
            "40 sampai 55 hari",
            "Lebih dari 60 hari",
            "",
            "",
            "B",
            "",
            "Siklus menstruasi fisiologis berlangsung antara 21 hingga 35 hari dengan lama perdarahan 3 hingga 7 hari.",
        ),
        (
            2,
            "Pilihan Ganda",
            "Dari faktor berikut, manakah yang termasuk empat pilar kesiapan berkeluarga menurut anjuran BKKBN?",
            "Kesiapan biologis dan kesehatan reproduksi",
            "Kesiapan psikologis dan pengelolaan emosi",
            "Kesiapan sosial dan komunikasi keluarga",
            "Kesiapan ekonomi dan kemandirian finansial",
            "Keempat kesiapan tersebut seluruhnya termasuk pilar kesiapan berkeluarga",
            "",
            "E",
            "",
            "Kesiapan berkeluarga mencakup kesiapan biologis, psikologis, sosial, dan finansial secara utuh.",
        ),
        (
            3,
            "Skala Likert",
            "Setelah mempelajari materi SIKERA, seberapa siap Anda menjaga kebersihan organ reproduksi secara rutin setiap hari?",
            "Sangat Tidak Siap",
            "Tidak Siap",
            "Kurang Siap",
            "Cukup Siap",
            "Siap",
            "Sangat Siap",
            "",
            "0, 1, 2, 3, 4, 5",
            "Skala Likert 6 tingkat (0 sampai 5) untuk mengukur kesiapan praktik higienitas reproduksi pasca intervensi.",
        ),
        (
            4,
            "Skala Likert",
            "Saya merasa ragu untuk menolak ajakan pasangan meskipun ajakan tersebut melanggar batasan kesehatan reproduksi saya.",
            "Sangat Setuju",
            "Setuju",
            "Ragu-ragu",
            "Tidak Setuju",
            "Sangat Tidak Setuju",
            "",
            "",
            "1, 2, 3, 4, 5",
            "Pernyataan terbalik (unfavorable): skor tertinggi diberikan pada jawaban Sangat Tidak Setuju.",
        ),
    ]

    apply_sheet_table(
        ws=ws1,
        title="FORMAT UNGGAH SOAL POST-TEST AKHIR SIKERA (BANK SOAL UMUM)",
        subtitle="Panduan: Soal Post-Test bersifat umum tanpa pengelompokan modul dan dikerjakan 3 hari setelah seluruh modul selesai. Ubah atau hapus baris contoh sebelum mengunggah.",
        headers=headers_posttest,
        rows=sample_posttest,
        col_widths=[8, 18, 44, 24, 24, 24, 24, 24, 22, 24, 24, 44],
        center_cols={1, 2, 10, 11},
        header_fill_key="header_pine",
        zebra_fill_key="zebra_mint",
        styles=styles,
        format_dropdown_col_letter="B",
    )

    ws2 = wb.create_sheet(title="2. Petunjuk & Ketentuan")
    guide_headers = [
        "Kolom",
        "Status",
        "Format Nilai yang Diterima",
        "Keterangan Pengisian",
    ]
    guide_rows = [
        ("No.", "Opsional", "Angka urut (1, 2, 3, ...)", "Penanda urutan baris pada lembar kerja agar mudah diperiksa."),
        ("Bentuk Soal*", "Wajib", "Pilihan Ganda atau Skala Likert", "Bank soal Post-Test dapat mencampur soal Pilihan Ganda dan Skala Likert dalam satu evaluasi untuk perhitungan skor N-Gain."),
        ("Teks Pertanyaan*", "Wajib", "Teks (maksimal 2000 karakter)", "Pertanyaan atau pernyataan evaluasi akhir lintas seluruh modul."),
        ("Pilihan A* sampai Pilihan F", "Minimal 2 opsi (A dan B wajib)", "Teks (maksimal 1000 karakter per opsi)", "Biarkan kolom pilihan yang tidak digunakan kosong. Tambahkan kolom Pilihan G sampai Pilihan Z di kanan bila memerlukan opsi tambahan."),
        ("Kunci Jawaban (Khusus PG)", "Wajib untuk Pilihan Ganda", "Satu huruf opsi terisi (A, B, C, ...)", "Kosongkan untuk Skala Likert. Huruf kunci harus sesuai dengan salah satu pilihan yang terisi."),
        ("Bobot Poin Likert (0-5)", "Wajib untuk Skala Likert", "Daftar angka bulat 0 sampai 5 dipisah koma (misal: 0, 1, 2, 3, 4, 5 atau 5, 4, 3, 2, 1)", "Kosongkan untuk Pilihan Ganda. Jumlah bobot poin harus sama dengan jumlah pilihan terisi, dan minimal satu pilihan bernilai lebih dari 0. Format A=0, B=1, dst. juga didukung."),
        ("Pembahasan Ilmiah (Opsional)", "Opsional", "Teks (maksimal 2000 karakter)", "Penjelasan ilmiah atau catatan analisis instrumen."),
        ("Cakupan Bank Soal", "Informasi Sistem", "Umum lintas modul (tanpa Nomor Modul)", "Seluruh soal yang diunggah pada menu Post-Test disimpan sebagai evaluasi akhir terpadu tanpa label modul. Jika Anda memakai ulang berkas soal Pre-Test, kolom nomor modul akan diabaikan otomatis."),
    ]
    apply_sheet_table(
        ws=ws2,
        title="PETUNJUK PENGISIAN TEMPLATE SOAL POST-TEST AKHIR SIKERA",
        subtitle="Baca ketentuan berikut sebelum mengisi dan mengunggah berkas soal Post-Test ke sistem SIKERA.",
        headers=guide_headers,
        rows=guide_rows,
        col_widths=[28, 22, 38, 60],
        center_cols={2},
        header_fill_key="header_night",
        zebra_fill_key="zebra_warm",
        styles=styles,
    )

    output_file = os.path.join(output_dir, "format_soal_posttest_sikera.xlsx")
    wb.save(output_file)
    print(f"Generated Post-Test template: {output_file}")


def main():
    output_dir = os.path.join(os.path.dirname(__file__), "..", "public", "templates")
    os.makedirs(output_dir, exist_ok=True)
    styles = make_styles()
    build_pretest_template(output_dir, styles)
    build_posttest_template(output_dir, styles)


if __name__ == "__main__":
    main()
