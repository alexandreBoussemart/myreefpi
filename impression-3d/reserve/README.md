# Flotteur de la réserve d'eau osmosée : support et boîte des soudures

Équerre aux arêtes arrondies, collée au silicone contre la vitre de la réserve : la plaque est la surface à
coller, la tablette percée porte le flotteur (capteur « cuve d'eau osmosée », le même que ceux de l'osmolateur).
Source paramétrable : `reserve.scad`.

![Pièce posée sur la vitre](apercu.png)

**Boîte des soudures** (`boite.scad`) : boîte et pince d'un seul bloc, à cheval sur la vitre de **4 ou 5 mm** (un fichier pour chacune), 14 × 20 × 27 mm avec son
couvercle clipsé. La boîte pend côté extérieur, au sec ; le fil du capteur (2 mm) entre par un tunnel au-dessus de la vitre, le
câble du Raspberry (4 mm) sort par-dessous.

![Boîte ouverte](apercu-boite.png)

**Version à coller** (capteur de trop-plein du refuge) : la même boîte sans la pince, 14 × 12 × 27 mm, dos plat rainuré à coller au
silicone sur la paroi extérieure. Même couvercle. Deux variantes : fil du capteur par le **dessus**, ou par le **côté** opposé au couvercle
(à droite vu de face, en haut).

![Boîte à coller, fil par le dessus](apercu-boite-a-coller.png)
![Boîte à coller, fil par le côté](apercu-boite-a-coller-cote.png)

## À imprimer

| Fichier (`stl/`) | Encombrement | Impression |
|---|---|---|
| `1. Support flotteur rouge.stl` | 36 × 48 × 38 | **dos sur le plateau** (déjà orienté), sans support ; PETG conseillé (pièce dans l'eau) |
| `2. Boite soudures - vitre 4 mm noir.stl` **ou** `… - vitre 5 mm noir.stl` | 27 × 20 × 13 | une seule, selon la vitre ; sur le côté, ouverture en haut (déjà orientée), sans support |
| `2. Boite soudures - à coller noir.stl` **ou** `… - à coller, capteur sur le côté noir.stl` | 27 × 12 × 13 | pour le refuge, une seule ; sur le côté, ouverture en haut (déjà orientée), sans support |
| `3. Couvercle soudures rouge.stl` | 27 × 12 × 5 | face extérieure sur le plateau, sans support |

`assemblage.stl` / `.3mf` : support posé sur la vitre avec un flotteur schématique, **pas à imprimer**.

## Montage du support

1. Visser le flotteur avant de coller : filetage vers le haut à travers la tablette (joint dessous), écrou plastique dessus.
2. Choisir la hauteur : l'alerte « niveau bas » part quand l'eau descend à environ **3 cm sous la tablette** (estimation, à
   vérifier dans un verre d'eau), et le flotteur descend 5 cm sous la tablette.
3. Vitre vidée à cet endroit, sèche et dégraissée. Poncer légèrement le dos, y étaler du **silicone pour aquarium** (sans
   anti-moisissure) en remplissant les rainures, puis presser.
4. Maintenir avec du ruban adhésif et laisser sécher le temps indiqué sur le tube avant de remettre de l'eau.

Sens du contact : page **Capteurs** de l'appli.

## Montage de la boîte

1. Enfiler le fil du capteur dans le trou côté eau et le câble du Raspberry par le trou du dessous, les faire ressortir par le
   côté ouvert.
2. Souder hors de la boîte, une gaine thermorétractable par fil, soudures décalées l'une de l'autre, puis tout rentrer.
3. Une goutte de silicone autour du câble de 4 mm pour qu'il ne tire pas sur les soudures. Clipser le couvercle (encoche au
   milieu du bord pour le rouvrir à l'ongle) et poser la boîte sur la vitre.

Version à coller : la fixer d'abord (paroi sèche et dégraissée, silicone dans les rainures), souder ensuite, et mettre aussi une goutte
de silicone autour du fil du capteur, à l'entrée du trou, pour que l'eau ne suive pas le fil jusqu'aux soudures.

## Réglages

En tête de `boite.scad` : `vitre`, `fil_capteur`, `cable_pi` (0,4 mm de jeu ajouté), `cavite` (place pour les soudures).

En tête de `reserve.scad` : `filetage_d` (10,6 mm pour un filetage M10), `capteur_y` (distance entre l'axe du flotteur et la
vitre, 20 mm), `l` et `h` (largeur et hauteur de la plaque).

## Régénérer

```bash
make impression-3d     # tous les STL, dont reserve/stl/
```
