"""
LLM yardımcıları: bilgisayarda çalışan Ollama üzerinden yerel bir dil modeli kullanır.
Modeli değiştirmek için sadece LLM_MODEL değerini değiştirmek yeterlidir.
"""
import json
import os
import re

import ollama
from pydantic import BaseModel

LLM_MODEL = os.getenv("LLM_MODEL", "qwen2.5:7b")


# ---------------------------------------------------------------------------
# 1) İlan metninden araç bilgisi çıkarma
# ---------------------------------------------------------------------------

class IlandanBilgi(BaseModel):
    """LLM'in ilan metninden çıkaracağı alanlar. Metinde olmayan alan boş (None) kalır."""
    marka: str | None = None
    seri: str | None = None
    model: str | None = None
    yil: int | None = None
    kilometre: int | None = None
    vites_tipi: str | None = None
    yakit_tipi: str | None = None
    kasa_tipi: str | None = None
    renk: str | None = None
    motor_hacmi: float | None = None
    motor_gucu: float | None = None
    degisen_sayisi: int | None = None
    boyali_sayisi: int | None = None


# Küçük modeller kuraldan çok örnekten öğrenir: talimata bir örnek ilan ve doğru çıktısı ekliyoruz
ORNEK_ILAN = "Galeriden 2019 Volkswagen Passat 1.6 TDI Highline, otomatik, dizel, 98.000 km, siyah, 120 hp. Boyasız, değişensiz."
ORNEK_CIKTI = {
    "marka": "Volkswagen", "seri": "Passat", "model": "1.6 TDI Highline", "yil": 2019,
    "kilometre": 98000, "vites_tipi": "Otomatik", "yakit_tipi": "Dizel", "kasa_tipi": None,
    "renk": "Siyah", "motor_hacmi": 1600, "motor_gucu": 120,
    "degisen_sayisi": 0, "boyali_sayisi": 0,
}

ILAN_TALIMATI = f"""Sen ikinci el araç ilanlarını okuyan bir asistansın.
Verilen ilan metninden araç bilgilerini çıkar ve JSON olarak döndür.

Kurallar:
- Sadece metinde açıkça yazan bilgileri doldur. Yazmayan alanı null bırak, asla tahmin etme.
- yil: metindeki 4 haneli model yılı, örneğin "2017" -> 2017.
- marka: "Renault", "Volkswagen", "Fiat" gibi. seri: "Clio", "Passat", "Egea" gibi.
- model: motor ve paket bilgisi, örneğin "1.5 dCi Joy" veya "1.6 TDI Highline".
- kilometre: tam sayı. "145 bin km" -> 145000, "85.000 km" -> 85000.
- vites_tipi: yalnızca "Düz", "Otomatik" veya "Yarı Otomatik". "manuel" -> "Düz".
- yakit_tipi: "Benzin", "Dizel", "LPG & Benzin", "Hibrit" veya "Elektrik".
- renk: ilk harfi büyük, örneğin "Beyaz", "Siyah", "Gri".
- motor_hacmi: cc cinsinden. "1.5" -> 1500, "1.6" -> 1600, "1461 cc" -> 1461.
- motor_gucu: beygir (HP) cinsinden sayı.
- "boyasız" veya "boya yok" -> boyali_sayisi 0. "değişensiz" veya "değişen yok" -> degisen_sayisi 0.
  "hatasız" -> ikisi de 0. "2 parça boyalı" -> boyali_sayisi 2.

Örnek ilan: {ORNEK_ILAN}
Örnek çıktı: {json.dumps(ORNEK_CIKTI, ensure_ascii=False)}
"""

RENKLER = ["Beyaz", "Siyah", "Gri", "Gümüş", "Kırmızı", "Mavi", "Lacivert",
           "Yeşil", "Sarı", "Turuncu", "Kahverengi", "Bej", "Bordo", "Füme", "Mor"]


def kurallarla_tamamla(metin: str, bilgi: IlandanBilgi) -> IlandanBilgi:
    """LLM'in atladığı kesin bilgileri düzenli ifadelerle (regex) tamamlar.
    Sadece boş kalan alanlara dokunur, LLM'in bulduklarını değiştirmez."""
    kucuk = metin.lower()

    if bilgi.yil is None:
        yil = re.search(r"\b(19[5-9]\d|20[0-2]\d)\b", metin)
        if yil:
            bilgi.yil = int(yil.group(1))

    if bilgi.degisen_sayisi is None and re.search(r"değişen\s*yok|değişensiz|hatasız", kucuk):
        bilgi.degisen_sayisi = 0

    if bilgi.boyali_sayisi is None and re.search(r"boya\s*yok|boyasız|hatasız", kucuk):
        bilgi.boyali_sayisi = 0

    if bilgi.renk is None:
        for renk in RENKLER:
            if renk.lower() in kucuk:
                bilgi.renk = renk
                break

    return bilgi


def ilandan_bilgi_cikar(metin: str) -> IlandanBilgi:
    """İlan metnini LLM'e verir, sonra kurallarla eksikleri tamamlar."""
    cevap = ollama.chat(
        model=LLM_MODEL,
        messages=[
            {"role": "system", "content": ILAN_TALIMATI},
            {"role": "user", "content": metin},
        ],
        # Modelin cevabını bu JSON şemasına uymaya zorlar
        format=IlandanBilgi.model_json_schema(),
        # 0 = her seferinde aynı, tutarlı cevap
        options={"temperature": 0},
    )
    bilgi = IlandanBilgi.model_validate_json(cevap.message.content)
    return kurallarla_tamamla(metin, bilgi)


# ---------------------------------------------------------------------------
# 2) Fiyat tahminini açıklama
# ---------------------------------------------------------------------------
# İş bölümü: LLM sadece yaşın ve kilometrenin etkisini doğal bir dille anlatır.
# Boya/değişen yorumu, fiyat aralığı ve tarih notu kesin bilgi olduğu için Python'da yazılır.

ACIKLAMA_SISTEM = (
    "Sen Türkçe konuşan bir ikinci el araç değerleme asistanısın. "
    "Cevaplarını YALNIZCA Türkçe yaz. Çince, İngilizce veya başka bir dil asla kullanma."
)

# Çince, Japonca ve Korece karakterler: cevapta bunlardan biri varsa dil kaymış demektir
YABANCI_KARAKTER = re.compile(r"[\u3040-\u30ff\u3400-\u9fff\uac00-\ud7af]")
RAKAM = re.compile(r"\d")   # LLM'in sayı yazıp yazmadığını kontrol etmek için


def tl(sayi: float) -> str:
    """705000 -> '705.000 TL'"""
    return f"{sayi:,.0f} TL".replace(",", ".")


def km_yazisi(kilometre) -> str:
    """145000 -> '145.000'"""
    return f"{int(kilometre):,}".replace(",", ".")


def hasar_cumlesi(arac: dict) -> str:
    """Boya/değişen durumunun fiyata etkisini kesin kuralla yazar."""
    degisen = arac.get("degisen_sayisi")
    boyali = arac.get("boyali_sayisi")
    if degisen is None and boyali is None:
        return "Boya/değişen bilgisi belirtilmediği için tahmin bu bilgi olmadan yapıldı."
    degisen, boyali = degisen or 0, boyali or 0
    if degisen == 0 and boyali == 0:
        return "Araçta değişen veya boyalı parça olmaması fiyatı olumlu etkiliyor."
    parcalar = []
    if degisen:
        parcalar.append(f"{degisen} değişen")
    if boyali:
        parcalar.append(f"{boyali} boyalı")
    return f"Araçtaki {' ve '.join(parcalar)} parça, hasarsız benzerlerine göre fiyatı aşağı çekiyor."


def sonuc_cumlesi(sonuc: dict) -> str:
    """Tahmin, aralık ve veri dönemi notu."""
    return (f"Modelin tahmini {tl(sonuc['tahmini_fiyat'])}, olası aralık "
            f"{tl(sonuc['alt_sinir'])} – {tl(sonuc['ust_sinir'])}. "
            f"Tahmin Haziran 2025 ilan fiyatlarına dayanmaktadır.")


def yas_km_yedek(arac: dict) -> str:
    """LLM düzgün Türkçe cevap veremezse kullanılan şablon cümle."""
    return (f"Aracınız {arac['yil']} model ve {km_yazisi(arac['kilometre'])} kilometrede; "
            f"yaşı ve kullanım miktarı ikinci el değerini belirleyen en önemli etkenlerdendir.")


def tahmini_acikla(arac: dict, sonuc: dict) -> str:
    """Tahmini açıklar: yaş/km yorumunu LLM, geri kalanını kurallar yazar."""
    istem = (
        f"Bir ikinci el araç: {arac['marka']} {arac['seri']} {arac.get('model') or ''}, "
        f"{arac['yil']} model, {km_yazisi(arac['kilometre'])} kilometrede.\n"
        "Bu aracın yaşının ve kilometresinin ikinci el fiyatına etkisini araç sahibine "
        "2 kısa cümleyle, sade bir Türkçeyle açıkla. "
        "Sadece yaş ve kilometreden bahset. Hiç sayı yazma; fiyat, fiyat aralığı, boya, değişen veya tarih yazma."
    )

    giris = None
    # En fazla iki deneme: cevap boşsa veya Türkçe dışına kaymışsa tekrar dene
    for _ in range(2):
        try:
            cevap = ollama.chat(
                model=LLM_MODEL,
                messages=[
                    {"role": "system", "content": ACIKLAMA_SISTEM},
                    {"role": "user", "content": istem},
                ],
                options={"temperature": 0.2},
            )
        except Exception:
            # Ollama kapalı veya ulaşılamıyor: fiyat yine verilsin, açıklama şablonla yazılsın
            break
        metin = cevap.message.content.strip()
        # Türkçe dışına kaydıysa ya da sayı yazdıysa (yanlış yaş/km uydurabiliyor) tekrar dene
        if metin and not YABANCI_KARAKTER.search(metin) and not RAKAM.search(metin):
            giris = metin
            break

    if giris is None:
        giris = yas_km_yedek(arac)

    return f"{giris} {hasar_cumlesi(arac)} {sonuc_cumlesi(sonuc)}"


# ---------------------------------------------------------------------------
# 3) Bütçe önerisinden satın alma tavsiyesi
# ---------------------------------------------------------------------------
# İş bölümü yine aynı: hangi 3 aracın seçileceğine ve sayılara Python karar verir
# (api/oneri.py -> en_mantikli_secenekler). LLM sadece "neden" cümlelerini yazar.

class Tavsiye(BaseModel):
    """LLM'in döndüreceği kalıp: her araç için bir neden cümlesi ve bir genel ipucu."""
    nedenler: list[str]
    genel_ipucu: str


TAVSIYE_SISTEM = (
    "Sen ikinci el araç almak isteyen birine yardım eden bir danışmansın. "
    "Sadece Türkçe yaz. Kısa, sade ve samimi cümleler kur. "
    "Sana verilen bilgilerin dışına çıkma, yeni bilgi uydurma ve hiç sayı yazma."
)
YEDEK_IPUCU = ("Satın almadan önce aracı mutlaka bir ekspertize göster, tramer kaydını sorgula "
               "ve mümkünse bakım geçmişini iste.")


def tercih_yazisi(tercihler: dict) -> str:
    """Kullanıcının seçtiği tercihleri cümle içinde kullanılacak hâle getirir."""
    parcalar = []
    if tercihler.get("vites_tipi"):
        parcalar.append(f"{tercihler['vites_tipi'].lower()} vites")
    if tercihler.get("yakit_tipi"):
        parcalar.append(f"{tercihler['yakit_tipi'].lower()} yakıt")
    if tercihler.get("kasa_tipi"):
        parcalar.append(f"{tercihler['kasa_tipi'].lower()} kasa")
    if tercihler.get("en_fazla_yas") is not None:
        parcalar.append("genç bir araç")
    if tercihler.get("en_fazla_km") is not None:
        parcalar.append("düşük kilometre")
    return ", ".join(parcalar) if parcalar else "özel bir tercih belirtmedi"


def yedek_neden(arac: dict) -> str:
    """LLM çalışmazsa, Python'un bulduğu güçlü yanlardan basit bir cümle kurar."""
    yanlar = " ve ".join(arac["guclu_yanlar"])
    return f"{arac['marka']} {arac['seri']}: {yanlar[0].upper() + yanlar[1:]}."


def tavsiye_yaz(secilenler: list[dict], tercihler: dict) -> dict:
    """Seçilen araçlar için LLM'e kısa neden cümleleri ve bir genel ipucu yazdırır."""
    satirlar = [
        f"{i}. {a['marka']} {a['seri']}: {', '.join(a['guclu_yanlar'])}"
        for i, a in enumerate(secilenler, start=1)
    ]
    istem = (
        f"Kullanıcının tercihleri: {tercih_yazisi(tercihler)}.\n"
        "Bütçesine uyan araçlar arasından şu seçenekler öne çıktı:\n"
        + "\n".join(satirlar) + "\n\n"
        f"Her araç için sırayla bir cümle yaz (toplam {len(secilenler)} cümle): "
        "aracın neden mantıklı bir seçim olduğunu sadece yukarıdaki bilgilere dayanarak anlat. "
        "Sonra ikinci el araç alırken dikkat etmesi gereken tek cümlelik genel bir ipucu yaz. "
        "Hiç sayı yazma."
    )

    for _ in range(2):   # En fazla iki deneme
        try:
            cevap = ollama.chat(
                model=LLM_MODEL,
                messages=[{"role": "system", "content": TAVSIYE_SISTEM},
                          {"role": "user", "content": istem}],
                format=Tavsiye.model_json_schema(),
                options={"temperature": 0.3},
            )
            sonuc = Tavsiye.model_validate_json(cevap.message.content)
        except Exception:
            break   # Ollama kapalı ya da cevap kalıba uymadı: yedek cümleler kullanılır
        tum_metin = " ".join(sonuc.nedenler) + " " + sonuc.genel_ipucu
        # Kontroller: cümle sayısı doğru mu, Çince'ye kaydı mı, sayı uydurdu mu?
        if (len(sonuc.nedenler) == len(secilenler)
                and not YABANCI_KARAKTER.search(tum_metin)
                and not RAKAM.search(tum_metin)):
            return {"nedenler": [n.strip() for n in sonuc.nedenler],
                    "genel_ipucu": sonuc.genel_ipucu.strip(), "kaynak": "llm"}

    return {"nedenler": [yedek_neden(a) for a in secilenler],
            "genel_ipucu": YEDEK_IPUCU, "kaynak": "yedek"}

