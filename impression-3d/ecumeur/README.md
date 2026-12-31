# Boîtiers à prise GX-12 : capteurs de l'écumeur et du refuge

Petit boîtier (20 × 20 × 19 mm) collé à plat au silicone sur une surface horizontale de l'écumeur : le câble du flotteur du godet (3 mm)
entre par un côté, au ras du fond, et l'embase **GX-12** est vissée dans le couvercle clipsé, sur le dessus. Source paramétrable : `boite.scad`.

![Boîtier collé sur l'écumeur](apercu.png)
![Couvercle ouvert](apercu-ouvert.png)

**Version refuge** (flotteur de trop-plein, `variante = "refuge"`) : même boîtier et même couvercle, **dos** rainuré collé sur la paroi
extérieure, prise vers le haut, câble de 2 mm par le côté droit (vu de face), en bas.

![Version refuge, collée sur la paroi](apercu-refuge.png)

## À imprimer

| Fichier (`stl/`) | Encombrement | Impression |
|---|---|---|
| `1. Boite capteur ecumeur noir.stl` | 20 × 20 × 17 | ouverture en haut (déjà orientée), sans support |
| `2. Couvercle capteur ecumeur rouge.stl` | 20 × 20 × 5 | face extérieure sur le plateau (déjà orienté), sans support |
| `3. Boite capteur refuge noir.stl` | 20 × 20 × 17 | pour le refuge, avec un 2e couvercle n° 2 ; ouverture en haut (déjà orientée), sans support |

`assemblage.stl` / `.3mf` : boîtier monté avec une embase schématique, **pas à imprimer**.

## Montage

1. Coller la face à 4 rainures (dessous, ou dos pour le refuge, ouverture vers le haut) au silicone sur une surface sèche et dégraissée. Laisser sécher.
2. Visser l'embase dans le couvercle, écrou à l'intérieur entre les 4 languettes.
3. Enfiler le câble du capteur par le trou du côté et le faire ressortir par l'ouverture.
4. Souder sur l'embase, une gaine thermorétractable par fil : **broche 3 = fil 1, broche 4 = fil 2**, 1 et 2 libres (connecteur
   « Capteur écumeur » ou « Trop-plein refuge », page Câblage › Connecteurs).
5. Tirer doucement le surplus de câble vers l'extérieur, clipser le couvercle. Une goutte de silicone autour du câble, contre l'eau et
   pour qu'il ne tire pas.

Pour rouvrir : encoche sur le devant, à l'ongle. Pour débrancher la fiche, tenir le couvercle.

## Réglages

En tête de `boite.scad` : `gx_trou` (12,2), `gx_ecrou` (16,2 sur les angles), `gx_arriere` (14,1 derrière la collerette), `sous_cosses`
(2,9 mm sous les cosses), `cable` (0,4 mm de jeu ajouté).
