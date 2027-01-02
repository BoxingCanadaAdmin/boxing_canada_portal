<?php
/**
 * The language of the page, and every word of the interface in French. English is the text in the code itself.
 * The scripts get the words they use from here too (js()), so there is one list. What comes from the analysis
 * (a bout's title, an event, the referee's notes) is shown as it was written.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Text {

	private static $lang = '';

	const FR = array(
		'* little time at this distance: a rough value.' => '* peu de temps à cette distance : valeur approximative.',
		'+5 s' => '+5 s',
		'−5 s' => '−5 s',
		'All bouts' => 'Tous les combats',
		'An import is already running. Try again in a minute.' => 'Une importation est déjà en cours. Réessayez dans une minute.',
		'Analysed {d}' => 'Analysé le {d}',
		'Arms in clear view' => 'Bras bien visibles',
		'Athlete review' => 'Revue des athlètes',
		'Blue corner' => 'Coin bleu',
		'Red corner' => 'Coin rouge',
		'Both boxers' => 'Les deux',
		'Bout' => 'Combat',
		'Bouts' => 'Combats',
		'Bout video' => 'Vidéo du combat',
		'Centre of one boxer to centre of the other: the usual value, and in brackets the range it stayed in for the middle half of the time.' => 'Du centre d’un adversaire au centre de l’autre : la valeur habituelle et, entre parenthèses, la plage où elle est restée pendant la moitié centrale du temps.',
		'Combinations' => 'Combinaisons',
		'Combinations of 2 / 3 / 4 or more' => 'Combinaisons de 2 / 3 / 4 coups ou plus',
		'Connect the repository under Manage, then import.' => 'Reliez le dépôt sous Gérer, puis importez.',
		'Directed at' => 'Auprès de',
		'Distance' => 'Distance',
		'Distance between the boxers' => 'Distance entre les adversaires',
		'Each bout video plays beside its ring map, from one set of controls, with the punch, distance and referee statistics.' => 'Chaque vidéo de combat se lit à côté de son plan du ring, avec une seule série de commandes, et avec les statistiques de coups, de distance et d’arbitrage.',
		'Estimate for the whole time' => 'Estimation pour toute la durée',
		'Full report (PDF): heat maps and charts' => 'Rapport complet (PDF) : cartes de chaleur et graphiques',
		'Full screen' => 'Plein écran',
		'Leave full screen' => 'Quitter le plein écran',
		'GitHub answered {code} for {path}.' => 'GitHub a répondu {code} pour {path}.',
		'GitHub can’t find {path} in {repo} (404). A private repository answers the same when the token can’t read it.' => 'GitHub ne trouve pas {path} dans {repo} (404). Un dépôt privé répond la même chose quand le jeton ne peut pas le lire.',
		'GitHub could not be reached: {why}' => 'Impossible de joindre GitHub : {why}',
		'GitHub refused the request ({code}). The token may not be allowed to read this repository, or GitHub’s hourly limit was reached.' => 'GitHub a refusé la demande ({code}). Le jeton n’a peut-être pas le droit de lire ce dépôt, ou la limite horaire de GitHub est atteinte.',
		'GitHub refused the token (401). It may have expired: make a new one and paste it under Connection.' => 'GitHub a refusé le jeton (401). Il a peut-être expiré : créez-en un nouveau et collez-le sous Connexion.',
		'Go to a round' => 'Aller à un round',
		'Hidden' => 'Masqué',
		'Hidden: only the people who manage Athlete review see this bout.' => 'Masqué : seules les personnes qui gèrent la Revue des athlètes voient ce combat.',
		'Import: {a} new, {u} updated, {s} unchanged.' => 'Importation : {a} nouveaux, {u} mis à jour, {s} inchangés.',
		'In brackets: the range the true rate most likely lies in.' => 'Entre parenthèses : la plage où se situe très probablement le rythme réel.',
		'Little time at this distance: a rough value' => 'Peu de temps à cette distance : valeur approximative',
		'Loading…' => 'Chargement…',
		'Longest combination' => 'Plus longue combinaison',
		'Manage' => 'Gérer',
		'Manage Athlete review' => 'Gérer la Revue des athlètes',
		'Measured for {p} of the round time.' => 'Mesurée pendant {p} du temps de combat.',
		'No animation link yet' => 'Pas encore de lien vers l’animation',
		'No bout matches.' => 'Aucun combat ne correspond.',
		'No bouts yet.' => 'Aucun combat pour le moment.',
		'Note' => 'Note',
		'Upload the animation to YouTube as unlisted, then paste its link here:' => 'Téléversez l’animation sur YouTube en mode non répertorié, puis collez son lien ici :',
		'Only the people who manage Athlete review can open this page.' => 'Seules les personnes qui gèrent la Revue des athlètes peuvent ouvrir cette page.',
		'Play' => 'Lecture',
		'Pause' => 'Pause',
		'Position in the bout video' => 'Position dans la vidéo du combat',
		'Press a time to play from three seconds before it. Step-ins filmed in close-up can be missing.' => 'Appuyez sur un temps pour lire à partir de trois secondes avant. Les interventions filmées en gros plan peuvent manquer.',
		'Punches' => 'Coups',
		'Punches are counted while the camera shows the arms clearly. The estimate scales that count to the whole round. An attack is a single punch or a combination.' => 'Les coups sont comptés quand la caméra montre clairement les bras. L’estimation ramène ce compte à tout le round. Une attaque est un coup isolé ou une combinaison.',
		'Punches counted' => 'Coups comptés',
		'Punches in combinations' => 'Coups dans des combinaisons',
		'Punches per minute' => 'Coups par minute',
		'Punches per minute at each distance' => 'Coups par minute selon la distance',
		'Referee' => 'Arbitre',
		'Referee: {n}' => 'Arbitre : {n}',
		'Result: {d}' => 'Résultat : {d}',
		'Result: {n}, {d}' => 'Résultat : {n}, {d}',
		'Ring map' => 'Plan du ring',
		'Round and clock' => 'Round et chrono',
		'Round {n}' => 'Round {n}',
		'R{n}' => 'R{n}',
		'Search by boxer, event or referee' => 'Rechercher un athlète, une compétition ou un arbitre',
		'Seconds between attacks, on average' => 'Secondes entre les attaques, en moyenne',
		'Sign in' => 'Se connecter',
		'Sign in to see the bout reviews.' => 'Connectez-vous pour voir les revues de combats.',
		'Single punches' => 'Coups isolés',
		'Speed' => 'Vitesse',
		'That doesn’t look like a GitHub token. Paste the whole token, with nothing before or after it.' => 'Cela ne ressemble pas à un jeton GitHub. Collez le jeton en entier, sans rien avant ni après.',
		'That doesn’t look like a YouTube link. Paste the video’s address, for example https://youtu.be/abcdefghijk.' => 'Cela ne ressemble pas à un lien YouTube. Collez l’adresse de la vidéo, par exemple https://youtu.be/abcdefghijk.',
		'That is the bout video itself. Paste the link of the animation.' => 'C’est la vidéo du combat elle-même. Collez le lien de l’animation.',
		'The animation of this bout is the older short form, which can’t be played in step with the video. A new analysis makes one that can.' => 'L’animation de ce combat est de l’ancien format court, qui ne peut pas se lire en même temps que la vidéo. Une nouvelle analyse en produit une qui le peut.',
		'The import did not work.' => 'L’importation n’a pas fonctionné.',
		'The referee stepped in {n} times: {r} at {red}, {b} at {blue}, {o} at both.' => 'L’arbitre est intervenu {n} fois : {r} auprès de {red}, {b} auprès de {blue}, {o} auprès des deux.',
		'The report could not be fetched just now.' => 'Le rapport n’a pas pu être récupéré pour le moment.',
		'The ring-map animation of this bout is not on YouTube yet, so the bout video plays alone.' => 'L’animation du plan du ring de ce combat n’est pas encore sur YouTube : la vidéo du combat se lit donc seule.',
		'There is no GitHub token yet. Paste one under Connection.' => 'Il n’y a pas encore de jeton GitHub. Collez-en un sous Connexion.',
		'This bout doesn’t exist.' => 'Ce combat n’existe pas.',
		'This bout has no YouTube video to play.' => 'Ce combat n’a pas de vidéo YouTube à lire.',
		'Time there' => 'Temps passé',
		'Usual distance from the referee to the point between the boxers: {d}.' => 'Distance habituelle entre l’arbitre et le point situé entre les adversaires : {d}.',
		'Video time' => 'Temps de la vidéo',
		'What' => 'Quoi',
		'When {n} punched' => 'Quand {n} frappait',
		'Write the repository as owner/name, for example BoxingCanadaAdmin/bout-analysis.' => 'Écrivez le dépôt sous la forme propriétaire/nom, par exemple BoxingCanadaAdmin/bout-analysis.',
		'Your account can’t open the bout reviews. Ask Boxing Canada to add you.' => 'Votre compte ne peut pas ouvrir les revues de combats. Demandez à Boxe Canada de vous ajouter.',
		'bouts/index.json is not the list that was expected.' => 'bouts/index.json n’est pas la liste attendue.',
		'ft' => 'pi',
		'punch by {n}' => 'coup de {n}',
		'referee steps in' => 'intervention de l’arbitre',
		'round' => 'round',
		'{tag}: could not be saved.' => '{tag} : n’a pas pu être enregistré.',
		'{tag}: its bout-data.json could not be read.' => '{tag} : son fichier bout-data.json n’a pas pu être lu.',
		'Judges’ scores' => 'Notes des juges',
		'Judge {n}' => 'Juge {n}',
		'Total' => 'Total',
		'Each score is red – blue: {red} – {blue}.' => 'Chaque note se lit rouge – bleu : {red} – {blue}.',
		'Cards for {red}: {r}. Cards for {blue}: {b}.' => 'Bulletins pour {red} : {r}. Bulletins pour {blue} : {b}.',
		'round {n}, {who}' => 'round {n}, {who}',
		'Warning with a point off: {list}. The totals include it.' => 'Avertissement avec un point en moins : {list}. Les totaux en tiennent compte.',
		'From Judging practice.' => 'Tirées de la Pratique du jugement.',
		'Whole bout' => 'Combat entier',
		'Estimate for the whole round' => 'Estimation pour tout le round',
		'Usual punch distance' => 'Distance de frappe habituelle',
		'Judges this round: {s}' => 'Juges pour ce round : {s}',
		'Judges’ totals: {s}' => 'Totaux des juges : {s}',
		'This video is not in Judging practice any more, or it has no YouTube link and round times.' => 'Cette vidéo n’est plus dans la Pratique du jugement, ou elle n’a pas de lien YouTube ni de temps de rounds.',
		'An analysis of this bout was already asked for.' => 'Une analyse de ce combat a déjà été demandée.',
		'This bout is already analysed.' => 'Ce combat est déjà analysé.',
		'GitHub did not accept the request ({code}). To ask for analyses, the token also needs “Issues: Read and write” on {repo}. Change the token’s permissions on GitHub, or make a new one, then try again.' => 'GitHub n’a pas accepté la demande ({code}). Pour demander des analyses, le jeton doit aussi avoir « Issues: Read and write » sur {repo}. Modifiez les permissions du jeton sur GitHub, ou créez-en un nouveau, puis réessayez.',
		'To ask for analyses from this page as well, also set Issues to “Read and write”.' => 'Pour demander aussi des analyses depuis cette page, réglez également Issues à « Read and write ».',
		'Ask for an analysis' => 'Demander une analyse',
		'The bouts of Judging practice are already on YouTube, with their round times and the judges’ scores. Asking puts a bout in the analysis queue. It shows under Bouts once it is analysed.' => 'Les combats de la Pratique du jugement sont déjà sur YouTube, avec les temps des rounds et les notes des juges. Une demande place le combat dans la file d’analyse. Il apparaît sous Combats une fois analysé.',
		'Judging practice has no videos yet.' => 'La Pratique du jugement n’a pas encore de vidéos.',
		'Search the videos' => 'Chercher dans les vidéos',
		'Video' => 'Vidéo',
		'Analysis' => 'Analyse',
		'Draft in Judging practice' => 'Brouillon dans la Pratique du jugement',
		'YouTube, from {t}' => 'YouTube, à partir de {t}',
		'1 round' => '1 round',
		'{n} rounds' => '{n} rounds',
		'Analysed: open it' => 'Analysé : l’ouvrir',
		'Asked {d}' => 'Demandée le {d}',
		'Queue item {n}' => 'Élément {n} de la file',
		'No video matches.' => 'Aucune vidéo ne correspond.',
		'Asked: the bout is in the analysis queue.' => 'Demande faite : le combat est dans la file d’analyse.',
		// the decisions a broadcast scorecard shows
		'win on points' => 'victoire aux points',
		'Win on points' => 'Victoire aux points',
		'break' => 'séparation',
		'word with one boxer' => 'remarque à un athlète',
		'Watch it on YouTube' => 'La regarder sur YouTube',
		'Before the bout' => 'Avant le combat',
		'After the bout' => 'Après le combat',
		'Break' => 'Repos',
		'in step' => 'synchronisé',
		'catching up' => 'rattrapage',
		'YouTube could not be reached, so the videos can’t play. Check the connection and load the page again.' => 'Impossible de joindre YouTube : les vidéos ne peuvent pas être lues. Vérifiez la connexion et rechargez la page.',
		'The ring-map animation can’t be played here (YouTube error {c}), so the bout video plays alone.' => 'L’animation du plan du ring ne peut pas être lue ici (erreur YouTube {c}) : la vidéo du combat se lit donc seule.',
		'The owner of this video doesn’t allow it to play on other websites.' => 'Le propriétaire de cette vidéo ne permet pas sa lecture sur d’autres sites.',
		'This video was removed or made private.' => 'Cette vidéo a été supprimée ou rendue privée.',
		'YouTube refused to play the video here because this page did not say which website it is (error 153). A privacy setting or plugin may be hiding it.' => 'YouTube a refusé de lire la vidéo ici parce que cette page n’a pas indiqué de quel site elle provient (erreur 153). Un réglage de confidentialité ou une extension le masque peut-être.',
		'YouTube could not play this video (error {c}).' => 'YouTube n’a pas pu lire cette vidéo (erreur {c}).',
		'Your browser did not let the video start from here. Press play in the bout video itself.' => 'Votre navigateur n’a pas laissé la vidéo démarrer d’ici. Appuyez sur lecture dans la vidéo du combat elle-même.',
		'Your browser did not let the ring map start by itself. Press play in the ring map once.' => 'Votre navigateur n’a pas laissé le plan du ring démarrer seul. Appuyez une fois sur lecture dans le plan du ring.',
		'You are signed out. Sign in again, then reload this page.' => 'Vous êtes déconnecté. Reconnectez-vous, puis rechargez cette page.',
		'That didn’t work (error {c}).' => 'Cela n’a pas fonctionné (erreur {c}).',
		'Connection' => 'Connexion',
		'The bouts are read from the private bout-analysis repository on GitHub. This website only reads it: it needs a token that can read that one repository and nothing else.' => 'Les combats sont lus dans le dépôt privé bout-analysis sur GitHub. Ce site ne fait que le lire : il lui faut un jeton qui peut lire ce seul dépôt, et rien d’autre.',
		'Repository' => 'Dépôt',
		'GitHub token' => 'Jeton GitHub',
		'A token is saved. Paste a new one to replace it.' => 'Un jeton est enregistré. Collez-en un nouveau pour le remplacer.',
		'Paste the token here' => 'Collez le jeton ici',
		'To make one: on GitHub, open Settings, Developer settings, Personal access tokens, Fine-grained tokens. Choose “Only select repositories” and pick bout-analysis. Under Repository permissions set Contents to “Read-only”. Copy the token and paste it here.' => 'Pour en créer un : sur GitHub, ouvrez Settings, Developer settings, Personal access tokens, Fine-grained tokens. Choisissez « Only select repositories » et sélectionnez bout-analysis. Sous Repository permissions, réglez Contents à « Read-only ». Copiez le jeton et collez-le ici.',
		'Look for new bouts every hour' => 'Chercher de nouveaux combats toutes les heures',
		'Save' => 'Enregistrer',
		'Save a token first' => 'Enregistrez d’abord un jeton',
		'Import now' => 'Importer maintenant',
		'Import everything again' => 'Tout réimporter',
		'Remove the token' => 'Retirer le jeton',
		'Last import: {d}' => 'Dernière importation : {d}',
		'Next one: {d}' => 'Prochaine : {d}',
		'The hourly import is off.' => 'L’importation horaire est désactivée.',
		'No token yet: nothing is imported.' => 'Pas encore de jeton : rien n’est importé.',
		'What the last imports did' => 'Ce que les dernières importations ont fait',
		'Who can see the reviews' => 'Qui peut voir les revues',
		'Everyone has to sign in. The people who manage Athlete review always see every bout. Others see the bouts that are shown.' => 'Tout le monde doit se connecter. Les personnes qui gèrent la Revue des athlètes voient toujours tous les combats. Les autres voient les combats affichés.',
		'Only the people listed here' => 'Seulement les personnes inscrites ici',
		'Everyone with an account on this website' => 'Toutes les personnes qui ont un compte sur ce site',
		'Email addresses of their accounts on this website, one on each line' => 'Adresses courriel de leurs comptes sur ce site, une par ligne',
		'The bout video and the animation play side by side once the animation is on YouTube. Upload it there as unlisted, then paste its link here.' => 'La vidéo du combat et l’animation se lisent côte à côte dès que l’animation est sur YouTube. Téléversez-la comme vidéo non répertoriée, puis collez son lien ici.',
		'Animation on YouTube' => 'Animation sur YouTube',
		'Shown' => 'Affiché',
		'Bout video on YouTube' => 'Vidéo du combat sur YouTube',
		'Link of the animation on YouTube' => 'Lien de l’animation sur YouTube',
		'Older short animation: it can’t play in step with the video.' => 'Ancienne animation courte : elle ne peut pas se lire en même temps que la vidéo.',
		'Shown: hide it' => 'Affiché : le masquer',
		'Hidden: show it' => 'Masqué : l’afficher',
		'Version {v}. New versions install by themselves.' => 'Version {v}. Les nouvelles versions s’installent d’elles-mêmes.',
		'Saved, with the new token.' => 'Enregistré, avec le nouveau jeton.',
		'Saved.' => 'Enregistré.',
		'Remove the token? Nothing is imported until a new one is saved. The bouts already here stay.' => 'Retirer le jeton? Rien n’est importé tant qu’un nouveau n’est pas enregistré. Les combats déjà ici restent.',
		'The token is removed.' => 'Le jeton est retiré.',
		'Saved: {n} people listed.' => 'Enregistré : {n} personnes inscrites.',
		'Saved: 1 person listed.' => 'Enregistré : 1 personne inscrite.',
		// tagging
		'Tag punches' => 'Annoter les coups',
		'Stop tagging' => 'Arrêter d’annoter',
		'Landed' => 'A touché',
		'Didn’t land' => 'N’a pas touché',
		'Punch, can’t tell' => 'Coup, difficile à dire',
		'Feint' => 'Feinte',
		'Not a punch' => 'Pas un coup',
		'{c} left' => 'reste {c}',
		'That was the last punch of the bout.' => 'C’était le dernier coup du combat.',
		'This punch is already here: say what it was.' => 'Ce coup est déjà ici : indiquez ce que c’était.',
		'That clinch was too short to keep. Mark where it starts, then where it ends.' => 'Cet accrochage était trop court pour être conservé. Marquez son début, puis sa fin.',
		'Your tags' => 'Vos annotations',
		'Of these, added by hand' => 'Dont ajoutés à la main',
		'Clinches: {n} · {s} s in all · {a} s each on average' => 'Accrochages : {n} · {s} s en tout · {a} s chacun en moyenne',
		'No clinch marked yet.' => 'Aucun accrochage marqué pour le moment.',
		'Remove this clinch' => 'Retirer cet accrochage',
		'Punch {i} of {n}' => 'Coup {i} sur {n}',
		'added by hand' => 'ajouté à la main',
		'The analysis found no punches in this bout. Add them by hand below.' => 'L’analyse n’a trouvé aucun coup dans ce combat. Ajoutez-les à la main ci-dessous.',
		'{n} of {m} tagged' => '{n} sur {m} annotés',
		'Clinch starts here' => 'L’accrochage commence ici',
		'Clinch ends here (it started at {c})' => 'L’accrochage finit ici (il a commencé à {c})',
		'Add a punch the analysis missed, at this moment:' => 'Ajouter un coup que l’analyse a manqué, à cet instant :',
		'Previous' => 'Précédent',
		'Play it again' => 'Le revoir',
		'Next' => 'Suivant',
		'What came of it?' => 'Qu’a-t-il donné?',
		'Which punch?' => 'Quel coup?',
		// the punches by the number coaches call them
		'Jab' => 'Jab',
		'Cross' => 'Direct arrière',
		'Lead hook' => 'Crochet avant',
		'Rear hook' => 'Crochet arrière',
		'Lead uppercut' => 'Uppercut avant',
		'Rear uppercut' => 'Uppercut arrière',
		'Punches by number' => 'Coups par numéro',
		'Number not said' => 'Numéro non indiqué',
		'Remove my tag' => 'Retirer mon annotation',
		'Keys: 1 to 6 say which punch it was, by its number (odd numbers are the lead hand, even numbers the rear hand). H, M, T, F or N say what came of it and go to the next one. J and L: the punch before and the one after. I: play it again. U: remove your tag. R or B: add a punch the analysis missed, at the moment the video shows (pause there first; , and . move a fifth of a second). G: where a clinch starts, then where it ends.' => 'Touches : 1 à 6 indiquent de quel coup il s’agit, par son numéro (les numéros impairs sont le bras avant, les numéros pairs le bras arrière). H, M, T, F ou N indiquent ce qu’il a donné et passent au suivant. J et L : le coup d’avant et celui d’après. I : le revoir. U : retirer votre annotation. R ou B : ajouter un coup que l’analyse a manqué, à l’instant que montre la vidéo (mettez d’abord en pause à cet instant; , et . déplacent d’un cinquième de seconde). G : le début d’un accrochage, puis sa fin.',
		'That tag can’t be kept as it is.' => 'Cette annotation ne peut pas être conservée telle quelle.',
		'That moment is not in this bout.' => 'Cet instant ne fait pas partie de ce combat.',
		'A clinch is kept when it lasts between {a} and {b} seconds. Mark its start and its end again.' => 'Un accrochage est conservé s’il dure entre {a} et {b} secondes. Marquez de nouveau son début et sa fin.',
		'This clinch overlaps one you already marked. Remove that one first.' => 'Cet accrochage en chevauche un que vous avez déjà marqué. Retirez d’abord celui-là.',
		'The tag could not be saved.' => 'L’annotation n’a pas pu être enregistrée.',
		'This bout has as many of your tags as it can take.' => 'Ce combat contient déjà le maximum de vos annotations.',
		'Tags' => 'Annotations',
		'On a bout’s page, “Tag punches” lets the people who see the reviews say what each punch was (landed, didn’t land, a feint, not a punch), add the punches the analysis missed and mark the clinches. The analysis learns from these tags.' => 'Sur la page d’un combat, « Annoter les coups » permet aux personnes qui voient les revues d’indiquer ce qu’était chaque coup (a touché, n’a pas touché, feinte, pas un coup), d’ajouter les coups que l’analyse a manqués et de marquer les accrochages. L’analyse apprend de ces annotations.',
		'Tags: {n} · Bouts tagged: {b} · People tagging: {p}' => 'Annotations : {n} · Combats annotés : {b} · Personnes qui annotent : {p}',
		'Download the tags' => 'Télécharger les annotations',
		'“Break”' => '« Break »',
		// tagging the referee: what they did (class-bcar-referee.php), why, and the panel
		'Referee review' => 'Revue de l’arbitrage',
		'Tag the referee' => 'Annoter l’arbitre',
		'Stop tagging the referee' => 'Arrêter d’annoter l’arbitre',
		'Choose a bout to watch its video beside the ring map and tag what the referee did.' => 'Choisissez un combat pour regarder sa vidéo à côté du plan du ring et annoter ce que l’arbitre a fait.',
		'Stop only' => 'Stop seulement',
		'Word with a boxer' => 'Remarque à un athlète',
		'Caution' => 'Observation',
		'Warning (point off)' => 'Avertissement (un point en moins)',
		'Eight count' => 'Compte de huit',
		'Doctor called' => 'Médecin appelé',
		'Ends the bout' => 'Met fin au combat',
		'Something else' => 'Autre chose',
		'Holding or clinch' => 'Tenue ou accrochage',
		'Pushing or wrestling' => 'Poussée ou lutte',
		'Low blow' => 'Coup bas',
		'Use of the head' => 'Usage de la tête',
		'Back of the head or back' => 'Derrière la tête ou dans le dos',
		'Open glove or slap' => 'Gant ouvert ou gifle',
		'Ducking low' => 'Esquive trop basse',
		'Passive' => 'Passivité',
		'Hitting after break or stop' => 'Coup après « break » ou « stop »',
		'Hurt or knocked down' => 'Ébranlé ou au tapis',
		'Injury or cut' => 'Blessure ou coupure',
		'Gumshield or equipment' => 'Protège-dents ou équipement',
		'Another reason' => 'Autre raison',
		'That was the last step-in of the bout.' => 'C’était la dernière intervention du combat.',
		'This step-in is already here: say what it was.' => 'Cette intervention est déjà ici : indiquez ce que c’était.',
		'What the referee did' => 'Ce que l’arbitre a fait',
		'For whom' => 'Pour qui',
		'Why' => 'Pourquoi',
		'Not said' => 'Non indiqué',
		'Step-ins you tagged: {n}' => 'Interventions que vous avez annotées : {n}',
		'No step-in tagged yet.' => 'Aucune intervention annotée pour le moment.',
		'Step-in {i} of {n}' => 'Intervention {i} sur {n}',
		'The analysis found no step-in in this bout. Add them by hand below.' => 'L’analyse n’a trouvé aucune intervention dans ce combat. Ajoutez-les à la main ci-dessous.',
		'Not a step-in' => 'Pas une intervention',
		'When' => 'Quand',
		'Starts here' => 'Commence ici',
		'Ends here' => 'Se termine ici',
		'Back 0.2 s' => 'Reculer de 0,2 s',
		'Ahead 0.2 s' => 'Avancer de 0,2 s',
		'Undo the new times' => 'Annuler les nouveaux temps',
		'{a} to {b} ({n} s)' => '{a} à {b} ({n} s)',
		'the analysis said {a} to {b}' => 'l’analyse indiquait {a} à {b}',
		'The end moved along with the start. Set it too if it is off.' => 'La fin a suivi le début. Réglez-la aussi si elle n’est pas juste.',
		'The start moved along with the end. Set it too if it is off.' => 'Le début a suivi la fin. Réglez-le aussi s’il n’est pas juste.',
		'Add a step-in at this moment' => 'Ajouter une intervention à cet instant',
		'Keys: 1 to 9 say what the referee did, R, B or X for whom, and a letter why; the same key again takes it back. L goes to the next step-in, J to the one before, I plays it again. N: the referee did not step in here. Y: it starts at the moment the video shows, Z: it ends there (, and . move a fifth of a second), Q: undo the new times. U: remove your tag. M: add a step-in the analysis missed, at the moment the video shows.' => 'Touches : 1 à 9 indiquent ce que l’arbitre a fait, R, B ou X pour qui, et une lettre pourquoi; la même touche une seconde fois l’annule. L passe à l’intervention suivante, J à la précédente, I la rejoue. N : l’arbitre n’est pas intervenu ici. Y : elle commence à l’instant que montre la vidéo, Z : elle se termine là (, et . déplacent d’un cinquième de seconde), Q : annuler les nouveaux temps. U : retirer votre annotation. M : ajouter une intervention que l’analyse a manquée, à l’instant que montre la vidéo.',
		'Who tags the referee' => 'Qui annote l’arbitre',
		'These people open every shown bout, from the same menu or from Officials Programs in the Member Portal, and tag only what the referee did. They don’t see the boxers’ statistics and can’t tag punches, unless they are also in the list above.' => 'Ces personnes ouvrent tous les combats affichés, à partir du même menu ou des Programmes des officiels dans le Portail des membres, et annotent seulement ce que l’arbitre a fait. Elles ne voient pas les statistiques des athlètes et ne peuvent pas annoter les coups, sauf si elles figurent aussi dans la liste ci-dessus.',
		'Referee tags' => 'Annotations de l’arbitre',
		'On a bout’s page, “Tag the referee” lets the people listed for it say what the referee did each time they stepped in, for which boxer and why, and add the step-ins the analysis missed.' => 'Sur la page d’un combat, « Annoter l’arbitre » permet aux personnes inscrites pour cela d’indiquer ce que l’arbitre a fait à chaque intervention, pour quel athlète et pourquoi, et d’ajouter les interventions que l’analyse a manquées.',
		'Download the referee tags' => 'Télécharger les annotations de l’arbitre',
	);

	/** The words assets/review.js (with assets/tagging.js and assets/referee.js) and assets/manage.js use. */
	const JS = array(
		'review' => array( 'Watch it on YouTube', 'Round {n}', 'Before the bout', 'After the bout', 'Break', 'Pause', 'Play', 'in step', 'catching up', 'YouTube could not be reached, so the videos can’t play. Check the connection and load the page again.', 'The ring-map animation can’t be played here (YouTube error {c}), so the bout video plays alone.', 'The owner of this video doesn’t allow it to play on other websites.', 'This video was removed or made private.', 'YouTube refused to play the video here because this page did not say which website it is (error 153). A privacy setting or plugin may be hiding it.', 'YouTube could not play this video (error {c}).', 'Bout video', 'Ring map', 'Your browser did not let the video start from here. Press play in the bout video itself.', 'Your browser did not let the ring map start by itself. Press play in the ring map once.', 'Leave full screen', 'Full screen', 'Tag punches', 'Stop tagging', 'Landed', 'Didn’t land', 'Punch, can’t tell', 'Feint', 'Not a punch', '{c} left', 'You are signed out. Sign in again, then reload this page.', 'That didn’t work (error {c}).', 'That was the last punch of the bout.', 'This punch is already here: say what it was.', 'That clinch was too short to keep. Mark where it starts, then where it ends.', 'Your tags', 'Of these, added by hand', 'R{n}', 'Clinches: {n} · {s} s in all · {a} s each on average', 'No clinch marked yet.', 'Remove this clinch', 'Punch {i} of {n}', 'added by hand', 'The analysis found no punches in this bout. Add them by hand below.', '{n} of {m} tagged', 'Clinch starts here', 'Clinch ends here (it started at {c})', 'Add a punch the analysis missed, at this moment:', 'Previous', 'Play it again', 'Next', 'What came of it?', 'Which punch?', 'Jab', 'Cross', 'Lead hook', 'Rear hook', 'Lead uppercut', 'Rear uppercut', 'Punches by number', 'Number not said', 'Remove my tag', 'Keys: 1 to 6 say which punch it was, by its number (odd numbers are the lead hand, even numbers the rear hand). H, M, T, F or N say what came of it and go to the next one. J and L: the punch before and the one after. I: play it again. U: remove your tag. R or B: add a punch the analysis missed, at the moment the video shows (pause there first; , and . move a fifth of a second). G: where a clinch starts, then where it ends.', 'Loading…', 'Tag the referee', 'Stop tagging the referee', 'Stop only', 'Word with a boxer', 'Caution', 'Warning (point off)', 'Eight count', 'Doctor called', 'Ends the bout', 'Something else', 'Holding or clinch', 'Pushing or wrestling', 'Low blow', 'Use of the head', 'Back of the head or back', 'Open glove or slap', 'Ducking low', 'Passive', 'Hitting after break or stop', 'Hurt or knocked down', 'Injury or cut', 'Gumshield or equipment', 'Another reason', 'That was the last step-in of the bout.', 'This step-in is already here: say what it was.', 'What the referee did', 'For whom', 'Why', 'Not said', 'Step-ins you tagged: {n}', 'No step-in tagged yet.', 'Step-in {i} of {n}', 'The analysis found no step-in in this bout. Add them by hand below.', 'Not a step-in', 'Add a step-in at this moment', 'When', 'Starts here', 'Ends here', 'Back 0.2 s', 'Ahead 0.2 s', 'Undo the new times', '{a} to {b} ({n} s)', 'the analysis said {a} to {b}', 'The end moved along with the start. Set it too if it is off.', 'The start moved along with the end. Set it too if it is off.', 'Keys: 1 to 9 say what the referee did, R, B or X for whom, and a letter why; the same key again takes it back. L goes to the next step-in, J to the one before, I plays it again. N: the referee did not step in here. Y: it starts at the moment the video shows, Z: it ends there (, and . move a fifth of a second), Q: undo the new times. U: remove your tag. M: add a step-in the analysis missed, at the moment the video shows.', 'Both boxers', '“Break”' ),
		'manage' => array( 'You are signed out. Sign in again, then reload this page.', 'That didn’t work (error {c}).', 'Connection', 'The bouts are read from the private bout-analysis repository on GitHub. This website only reads it: it needs a token that can read that one repository and nothing else.', 'Repository', 'GitHub token', 'A token is saved. Paste a new one to replace it.', 'Paste the token here', 'To make one: on GitHub, open Settings, Developer settings, Personal access tokens, Fine-grained tokens. Choose “Only select repositories” and pick bout-analysis. Under Repository permissions set Contents to “Read-only”. Copy the token and paste it here.', 'Look for new bouts every hour', 'Save', 'Save a token first', 'Import now', 'Import everything again', 'Remove the token', 'Last import: {d}', 'Next one: {d}', 'The hourly import is off.', 'No token yet: nothing is imported.', 'What the last imports did', 'Who can see the reviews', 'Everyone has to sign in. The people who manage Athlete review always see every bout. Others see the bouts that are shown.', 'Only the people listed here', 'Everyone with an account on this website', 'Email addresses of their accounts on this website, one on each line', 'Bouts', 'No bouts yet.', 'The bout video and the animation play side by side once the animation is on YouTube. Upload it there as unlisted, then paste its link here.', 'Bout', 'Animation on YouTube', 'Shown', 'Analysed {d}', 'Bout video on YouTube', 'Link of the animation on YouTube', 'Older short animation: it can’t play in step with the video.', 'Shown: hide it', 'Hidden: show it', 'Version {v}. New versions install by themselves.', 'Import: {a} new, {u} updated, {s} unchanged.', 'The import did not work.', 'Saved, with the new token.', 'Saved.', 'Remove the token? Nothing is imported until a new one is saved. The bouts already here stay.', 'The token is removed.', 'Saved: {n} people listed.', 'Saved: 1 person listed.', 'To ask for analyses from this page as well, also set Issues to “Read and write”.', 'Ask for an analysis', 'The bouts of Judging practice are already on YouTube, with their round times and the judges’ scores. Asking puts a bout in the analysis queue. It shows under Bouts once it is analysed.', 'Judging practice has no videos yet.', 'Search the videos', 'Video', 'Analysis', 'Draft in Judging practice', 'YouTube, from {t}', '1 round', '{n} rounds', 'Analysed: open it', 'Asked {d}', 'Queue item {n}', 'No video matches.', 'Asked: the bout is in the analysis queue.', 'Tags', 'On a bout’s page, “Tag punches” lets the people who see the reviews say what each punch was (landed, didn’t land, a feint, not a punch), add the punches the analysis missed and mark the clinches. The analysis learns from these tags.', 'Tags: {n} · Bouts tagged: {b} · People tagging: {p}', 'Download the tags', 'Who tags the referee', 'These people open every shown bout, from the same menu or from Officials Programs in the Member Portal, and tag only what the referee did. They don’t see the boxers’ statistics and can’t tag punches, unless they are also in the list above.', 'Referee tags', 'On a bout’s page, “Tag the referee” lets the people listed for it say what the referee did each time they stepped in, for which boxer and why, and add the step-ins the analysis missed.', 'Download the referee tags' ),
	);

	/** ar_lang in the address, then the shortcode's own choice, then the choice shared by all the Boxing Canada apps, then WordPress's. */
	public static function lang() {
		$ok = array( 'en', 'fr' );
		$l  = isset( $_GET['ar_lang'] ) && is_string( $_GET['ar_lang'] ) ? sanitize_key( wp_unslash( $_GET['ar_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $l, $ok, true ) ) {
			return $l;
		}
		if ( self::$lang ) {
			return self::$lang;
		}
		$l = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $l, $ok, true ) ) {
			return $l;
		}
		if ( function_exists( 'btm_request_lang' ) ) {
			return 'fr' === btm_request_lang() ? 'fr' : 'en';
		}
		$l = isset( $_COOKIE['btm_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['btm_lang'] ) ) : '';
		return in_array( $l, $ok, true ) ? $l : ( 0 === strpos( determine_locale(), 'fr' ) ? 'fr' : 'en' );
	}

	/** Fixes the language for what is drawn next ('' to go back to the page's own). */
	public static function force( $lang ) {
		self::$lang = in_array( $lang, array( 'en', 'fr' ), true ) ? $lang : '';
	}

	public static function t( $s, $vars = array() ) {
		$out = 'fr' === self::lang() && isset( self::FR[ $s ] ) ? self::FR[ $s ] : $s;
		foreach ( $vars as $k => $v ) {
			$out = str_replace( '{' . $k . '}', (string) $v, $out );
		}
		return $out;
	}

	/** For a script: its words in French, or nothing when the page is in English. */
	public static function js( $which = 'review' ) {
		$out = array();
		if ( 'fr' === self::lang() ) {
			foreach ( self::JS[ $which ] ?? array() as $s ) {
				if ( isset( self::FR[ $s ] ) ) {
					$out[ $s ] = self::FR[ $s ];
				}
			}
		}
		return (object) $out;
	}
}
