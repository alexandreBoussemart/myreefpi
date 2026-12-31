# Boîtier du capteur de l'écumeur

Petit boîtier (20 × 20 × 27 mm) collé au silicone sur l'écumeur : le câble du flotteur du godet (3 mm) entre par le dessus, l'embase
**GX-12** est vissée dans le couvercle clipsé, vers le bas. Source paramétrable : `boite.scad`.

![Boîtier collé sur l'écumeur](apercu.png)
![Couvercle ouvert](apercu-ouvert.png)

## À imprimer

| Fichier (`stl/`) | Encombrement | Impression |
|---|---|---|
| `1. Boite capteur ecumeur noir.stl` | 20 × 20 × 24 | ouverture en haut (déjà orientée), sans support |
| `2. Couvercle capteur ecumeur rouge.stl` | 20 × 20 × 6 | face extérieure sur le plateau (déjà orienté), sans support |

`assemblage.stl` / `.3mf` : boîtier monté avec une embase schématique, **pas à imprimer**.

## Montage

1. Coller le dos (face à 4 rainures) au silicone, ouverture vers le bas ; paroi sèche et dégraissée. Laisser sécher.
2. Visser l'embase dans le couvercle, écrou à l'intérieur entre les 4 languettes.
3. Enfiler le câble du capteur par le trou du dessus et le faire ressortir par l'ouverture.
4. Souder sur l'embase, une gaine thermorétractable par fil : **broche 3 = fil 1, broche 4 = fil 2**, 1 et 2 libres (connecteur
   « Capteur écumeur », page Câblage › Connecteurs).
5. Rentrer les fils, clipser le couvercle. Une goutte de silicone autour du câble, en haut, contre l'eau et pour qu'il ne tire pas.

Pour rouvrir : encoche sur le devant, à l'ongle.

## Réglages

En tête de `boite.scad` : `gx_trou` (12,2), `gx_ecrou` (16,2 sur les angles), `gx_derriere` (22 mm de place derrière la plaque),
`cable` (0,4 mm de jeu ajouté).
