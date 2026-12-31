# Support du flotteur de la réserve d'eau osmosée

Équerre aux arêtes arrondies, collée au silicone contre la vitre de la réserve : la plaque est la surface à
coller, la tablette percée porte le flotteur (capteur « cuve d'eau osmosée », le même que ceux de l'osmolateur).
Source paramétrable : `reserve.scad`.

![Pièce posée sur la vitre](apercu.png)

## À imprimer

| Fichier (`stl/`) | Encombrement | Impression |
|---|---|---|
| `1. Support flotteur rouge.stl` | 36 × 48 × 38 | **dos sur le plateau** (déjà orienté), sans support ; PETG conseillé (pièce dans l'eau) |

`assemblage.stl` / `.3mf` : pièce posée sur la vitre avec un flotteur schématique, **pas à imprimer**.

## Montage

1. Visser le flotteur avant de coller : filetage vers le haut à travers la tablette (joint dessous), écrou plastique dessus.
2. Choisir la hauteur : l'alerte « niveau bas » part quand l'eau descend à environ **3 cm sous la tablette** (estimation, à
   vérifier dans un verre d'eau), et le flotteur descend 5 cm sous la tablette.
3. Vitre vidée à cet endroit, sèche et dégraissée. Poncer légèrement le dos, y étaler du **silicone pour aquarium** (sans
   anti-moisissure) en remplissant les rainures, puis presser.
4. Maintenir avec du ruban adhésif et laisser sécher le temps indiqué sur le tube avant de remettre de l'eau.

Sens du contact : page **Capteurs** de l'appli.

## Réglages

En tête de `reserve.scad` : `filetage_d` (10,6 mm pour un filetage M10), `capteur_y` (distance entre l'axe du flotteur et la
vitre, 20 mm), `l` et `h` (largeur et hauteur de la plaque).

## Régénérer

```bash
make impression-3d     # tous les STL, dont reserve/stl/
```
