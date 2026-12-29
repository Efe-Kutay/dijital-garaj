"""
Bütçeye uygun, en çok tercih edilen araçlar.

Fikir: 50 bin ilanlık veri setinde bir araç modelinin ne kadar çok ilanı varsa,
piyasada o kadar çok tercih ediliyor demektir. Kullanıcının bütçesine uyan
ilanları seçip marka + seri bazında sayıyoruz ve en çok ilanı olanları öneriyoruz.
"""
from pathlib import Path

import pandas as pd

PROJE = Path(__file__).resolve().parent.parent
VERI_YOLU = PROJE / "ml" / "data" / "processed" / "arac_temiz.csv"
VERI_YILI = 2025      # İlanlar Haziran 2025 tarihli
ALT_ORAN = 0.6        # Bütçenin %60'ının altındaki ilanlar "bütçeye göre fazla ucuz" sayılır
EN_AZ_ILAN = 10       # Bir modelin önerilmesi için bütçe aralığında en az bu kadar ilanı olmalı
ORNEK_ILAN_SAYISI = 3 # Her öneri kartında gösterilecek gerçek ilan sayısı

# Veri seti API açılırken bir kere okunur
ilanlar = pd.read_csv(VERI_YOLU)


def ilanlari_filtrele(butce, vites_tipi=None, yakit_tipi=None, kasa_tipi=None,
                      en_fazla_yas=None, en_fazla_km=None) -> pd.DataFrame:
    """Bütçe aralığına ve kullanıcının seçtiği tercihlere uyan ilanları döndürür."""
    secim = ilanlar[(ilanlar["fiyat"] >= butce * ALT_ORAN) & (ilanlar["fiyat"] <= butce)]
    if vites_tipi:
        secim = secim[secim["vites_tipi"] == vites_tipi]
    if yakit_tipi:
        secim = secim[secim["yakit_tipi"] == yakit_tipi]
    if kasa_tipi:
        # "Hatchback" seçilince hem Hatchback/3 hem Hatchback/5 gelsin
        secim = secim[secim["kasa_tipi"].fillna("").str.startswith(kasa_tipi)]
    if en_fazla_yas is not None:
        secim = secim[secim["yas"] <= en_fazla_yas]
    if en_fazla_km is not None:
        secim = secim[secim["kilometre"] <= en_fazla_km]
    return secim


def ornek_ilanlar(bu_seri: pd.DataFrame) -> list[dict]:
    """Bir modelin bütçeye uyan ilanlarından en yeni ve en az kilometreli olanları seçer."""
    secilen = bu_seri.sort_values(["yas", "kilometre"]).head(ORNEK_ILAN_SAYISI)
    ilan_listesi = []
    for _, ilan in secilen.iterrows():
        ilan_listesi.append({
            "model": None if pd.isna(ilan["model"]) else ilan["model"],
            "yil": int(ilan["yil"]),
            "kilometre": int(ilan["kilometre"]),
            "fiyat": float(ilan["fiyat"]),
            "vites_tipi": ilan["vites_tipi"],
            "yakit_tipi": ilan["yakit_tipi"],
            "renk": None if pd.isna(ilan["renk"]) else ilan["renk"],
            "kimden": ilan["kimden"],
            "degisen_sayisi": int(ilan["degisen_sayisi"]),
            "boyali_sayisi": int(ilan["boyali_sayisi"]),
        })
    return ilan_listesi


def butceye_uygun_araclar(butce, adet=10, **tercihler) -> dict:
    """Bütçeye uyan ilanları marka + seri bazında gruplar, en çok ilanı olanları döndürür."""
    secim = ilanlari_filtrele(butce, **tercihler)

    gruplar = (
        secim.groupby(["marka", "seri"])
        .agg(ilan_sayisi=("fiyat", "size"),
             ortanca_fiyat=("fiyat", "median"),
             en_ucuz=("fiyat", "min"),
             ortanca_yas=("yas", "median"),
             ortanca_km=("kilometre", "median"))
        .query("ilan_sayisi >= @EN_AZ_ILAN")
        .sort_values("ilan_sayisi", ascending=False)
        .head(adet)
    )

    araclar = []
    for (marka, seri), satir in gruplar.iterrows():
        bu_seri = secim[(secim["marka"] == marka) & (secim["seri"] == seri)]
        modeller = bu_seri["model"].dropna()
        araclar.append({
            "marka": marka,
            "seri": seri,
            "populer_model": modeller.mode().iloc[0] if not modeller.empty else None,
            "ilan_sayisi": int(satir["ilan_sayisi"]),
            "tercih_payi": float(round(100 * satir["ilan_sayisi"] / len(secim), 1)),
            "ortanca_fiyat": round(float(satir["ortanca_fiyat"]), -3),
            "en_ucuz": round(float(satir["en_ucuz"]), -3),
            "model_yili": int(VERI_YILI - satir["ortanca_yas"]),
            "ortanca_km": int(round(float(satir["ortanca_km"]), -3)),
            "en_sik_vites": bu_seri["vites_tipi"].mode().iloc[0],
            "en_sik_yakit": bu_seri["yakit_tipi"].mode().iloc[0],
            "ornek_ilanlar": ornek_ilanlar(bu_seri),
        })

    return {
        "butce": butce,
        "alt_sinir": round(butce * ALT_ORAN, -3),
        "toplam_ilan": int(len(secim)),
        "araclar": araclar,
        "not": "Haziran 2025 arabam.com ilanlarına göre. Ortanca: ilanların tam ortasındaki değer.",
    }


def olcekle(degerler: list[float]) -> list[float]:
    """Değerleri 0 ile 1 arasına taşır (en küçük 0, en büyük 1). Hepsi aynıysa hepsi 0,5 olur."""
    en_kucuk, en_buyuk = min(degerler), max(degerler)
    if en_buyuk == en_kucuk:
        return [0.5 for _ in degerler]
    return [(d - en_kucuk) / (en_buyuk - en_kucuk) for d in degerler]


def en_mantikli_secenekler(araclar: list[dict], adet: int = 3) -> list[dict]:
    """
    Öneri listesinden en mantıklı 3 aracı puanlayarak seçer.
    Puan = %40 tercih edilme + %35 yenilik + %25 düşük kilometre.
    Her araca, neden seçildiğini anlatan kısa gerçekler (guclu_yanlar) eklenir.
    """
    if not araclar:
        return []
    tercih = olcekle([a["ilan_sayisi"] for a in araclar])
    yenilik = olcekle([a["model_yili"] for a in araclar])
    km = olcekle([a["ortanca_km"] for a in araclar])

    puanli = []
    for i, arac in enumerate(araclar):
        puan = 0.40 * tercih[i] + 0.35 * yenilik[i] + 0.25 * (1 - km[i])
        puanli.append({**arac, "puan": round(100 * puan)})
    puanli.sort(key=lambda a: a["puan"], reverse=True)
    secilenler = puanli[:adet]

    # Listenin geneline göre her aracın öne çıkan yanları (LLM bunları cümleye çevirecek)
    en_cok = max(a["ilan_sayisi"] for a in araclar)
    en_yeni = max(a["model_yili"] for a in araclar)
    en_az_km = min(a["ortanca_km"] for a in araclar)
    en_ucuz = min(a["ortanca_fiyat"] for a in araclar)
    for arac in secilenler:
        yanlar = []
        if arac["ilan_sayisi"] == en_cok:
            yanlar.append("listede en çok tercih edilen model")
        elif arac["ilan_sayisi"] >= 0.6 * en_cok:
            yanlar.append("piyasada çok tercih ediliyor, alıcısı ve satıcısı bol")
        if arac["model_yili"] == en_yeni:
            yanlar.append("listedeki en yeni araçlardan")
        if arac["ortanca_km"] == en_az_km:
            yanlar.append("listedeki en az kilometreli araç")
        if arac["ortanca_fiyat"] == en_ucuz:
            yanlar.append("listedeki en uygun fiyatlı araç")
        if not yanlar:
            yanlar.append("tercih edilme, yaş ve kilometre açısından dengeli")
        arac["guclu_yanlar"] = yanlar
    return secilenler
