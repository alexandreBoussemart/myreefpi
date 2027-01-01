# Support des capteurs de l'osmolateur

Support des **2 flotteurs** de l'osmolateur (capteur bas = « niveau OK », capteur haut = « trop haut »), accroché sur
la **vitre de 8 mm** de la décante. Tout est imprimé, **sans aucune vis** : le réglage en hauteur se fait par une
coulisse en queue d'aronde et une goupille imprimée. Source paramétrable : `osmolateur.scad`.

![Ensemble monté](apercu.png)

## Principe

- La **pince** se pose sur le haut de la vitre (8,3 mm, avec une petite bosse de serrage). La **plaque** descend
  contre la vitre, côté eau. Le **bloc « OSMO »** au poisson-clown, au point le plus haut, sert de boîte de soudure.
- Chaque capteur est vissé (son propre écrou plastique) dans un **curseur rouge**. Le curseur glisse dans une
  **rainure en queue d'aronde**, ouverte en bas, et se bloque par une **goupille** dans l'un des trous de la rainure.
- Il y a **un trou tous les 5 mm**, en face d'une **règle graduée en cm de niveau d'eau** (hauteur depuis le fond de la
  décante, de 9 à 23 cm). Les graduations 14 et 18 sont plus marquées. La **flèche du curseur** indique sur la règle
  le niveau d'eau auquel le capteur bascule.
- Réglage d'origine : **capteur bas à 14 cm** (rainure de gauche vue depuis l'eau), **capteur haut à 18 cm** (rainure
  de droite), pour un niveau d'eau normal de 15 cm et une vitre de 34 cm.
- Les fils des capteurs montent sous les **petits ponts** du milieu de la plaque et entrent dans le bloc par une fente
  en dessous.
  Les soudures (2 capteurs → 1 câble) se font dans la cavité, que l'on remplit ensuite de **silicone**. Le gros câble
  sort par le trou de Ø 7 côté extérieur de la décante.

## À imprimer (tout tient sur un plateau de 180 × 180 × 180, le support en diagonale)

| Fichier (`stl/`) | Pièce | Encombrement | Impression |
|---|---|---|---|
| `1. Support noir.stl` | pince, plaque, rainures, règle, petits ponts des fils, bloc des soudures | 218 × 72 × 27 | **sur le côté**, **en diagonale du plateau** (174 × 174 une fois tourné de 45°), sans support (flancs des ponts à 45°, flancs des rainures à 69°) |
| `2. Curseur capteur rouge - x2.stl` | curseur avec tablette du capteur (filetage M10) | 24 × 33 × 57 | **2 fois**, tablette sur le plateau, sans support |
| `3. Goupilles rouge.stl` | 4 goupilles Ø 3,9 (2 + 2 de rechange) | 41 × 8 × 13,5 | tête sur le plateau |
| `4. Capuchon des soudures rouge.stl` | ferme la cavité des soudures, poisson-clown gravé, rebord creux qui entre dans la cavité | 34 × 22 × 5 | dessus sur le plateau |
| `5. Support tuyau noir.stl` | pince du tuyau d'arrivée d'eau (voir plus bas) | 18 × 21 × 68 | tête en bas, le dessus sur le plateau (déjà orienté), sans support |

`assemblage.stl` / `.3mf` : ensemble monté sur la vitre (capteurs, vitre et eau schématiques), **pas à imprimer**.

## Montage

1. Visser chaque capteur dans son curseur : filetage vers le haut à travers la tablette (joint torique dessous),
   écrou plastique dessus. Le flotteur pend sous la tablette.
2. Engager les curseurs par le **bas** de la plaque dans leur rainure et les monter jusqu'à la graduation voulue.
3. Enfoncer la goupille à travers le curseur dans le trou de la plaque (tête crantée pour la retirer).
4. Enfiler les fils sous les petits ponts, puis dans la fente sous le bloc. Faire les soudures dans la cavité, avec de
   la gaine thermorétractable, sortir le câble par le trou extérieur, puis remplir la cavité de silicone.
5. Poser la pince sur la vitre.

## Support du tuyau

`tuyau.scad` : petite pince à part, à cheval sur la même vitre de 8 mm, avec un clip vertical côté eau pour le tuyau de **7 mm**
(diamètre extérieur). Le tuyau s'enfonce de face et coulisse en forçant un peu.

![Support du tuyau](apercu-tuyau.png)

- **Bout du tuyau toujours au-dessus de l'eau**, plus haut que le niveau « trop haut » : plongé dedans, il peut siphonner une fois la
  pompe arrêtée (la réserve se vide dans la décante, ou l'inverse).
- Laisser une boucle large au-dessus de la vitre pour ne pas plier le tuyau ; ne pas le faire couler sur les flotteurs.
- Réglages en tête du fichier : `vitre`, `tuyau`, `serrage` (trou 0,2 mm plus petit que le tuyau), `ouverture`.

## Réglage

- Le point de bascule d'un flotteur dépend du modèle. Le fichier suppose qu'il est **30 mm sous le dessous de la
  tablette** (`declenchement`). Pour vérifier, plonger le capteur dans un verre d'eau et mesurer le niveau où il bascule
  (multimètre en continuité, ou page Capteurs de l'appli). Si l'écart est grand, corriger `declenchement` et
  régénérer : la règle se recale toute seule. Sinon, décaler simplement le curseur d'un ou deux trous.
- Sens du contact (flotteur en haut = ouvert ou fermé) : se règle sur la page **Capteurs** de l'appli, ou en
  retournant le flotteur sur sa tige (clip en bout de tige).
- Paramètres utiles en tête de `osmolateur.scad` : `vitre`, `h_vitre`, `niveau_bas`, `niveau_haut`, `filetage_d`
  (10,6 mm pour un filetage M10), `declenchement`.

## Régénérer

```bash
make impression-3d     # tous les STL, dont osmolateur/stl/
```
