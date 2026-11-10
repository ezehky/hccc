<?php

namespace Database\Seeders;

use App\Enums\PrayerCategoryEnum;
use App\Enums\StatusDefault;
use App\Models\Prayer;

/**
 * The parish prayer book: the everyday prayers, the Order of Mass, the Rosary
 * with its mysteries for each day, Benediction, the Stations of the Cross,
 * confession and the Act of Contrition, the Marian prayers and a few
 * devotions.
 *
 * Seeded published, unlike the sacrament drafts: these are the Church's texts,
 * not the parish's requirements, so there is nothing local to check first. A
 * prayer the parish has already edited is never overwritten - each row is
 * found by its fixed slug and left alone once it exists, so a re-seed only
 * fills in what is missing.
 *
 * The texts are the traditional English ones. The Order of Mass gives the
 * structure and the people's responses; the Gloria, the Creed and the
 * Confiteor are named by their opening line, for the parish to complete from
 * the Missal it uses.
 *
 * A row marked 'replace' - the Stations of the Cross, in the parish's own
 * text - is the one exception to leaving rows alone: it is updated when its
 * title or body differs from the seeded version.
 *
 * The exception is a row marked 'draft': text the parish wrote rather than
 * received - the examinations of conscience for children, young people and
 * married people - is seeded unpublished, for the parish priest to read and
 * publish from the admin prayer book.
 *
 * The texts are written in RichTextSeeder's plain format.
 */
class PrayerSeeder extends RichTextSeeder
{
    public function run(): void
    {
        foreach ($this->book() as $categoryValue => $prayers) {
            foreach (array_values($prayers) as $index => $prayer) {
                $row = Prayer::query()->firstOrNew(['slug' => $prayer['slug']]);
                $content = $this->html($prayer['content']);

                // A 'replace' row is brought up to the seeded text when it
                // differs; any other row the parish may have edited is left alone.
                if ($row->exists) {
                    if (! ($prayer['replace'] ?? false) || ($row->title === $prayer['title'] && $row->content === $content)) {
                        continue;
                    }

                    $row->fill(['title' => $prayer['title'], 'summary' => $prayer['summary'] ?? $row->summary, 'content' => $content]);
                    $row->save();

                    continue;
                }

                $row->fill([
                    'prayer_category' => PrayerCategoryEnum::from($categoryValue),
                    'title' => $prayer['title'],
                    'summary' => $prayer['summary'] ?? null,
                    'content' => $content,
                    'prayer_days' => $prayer['days'] ?? null,
                    'flow_order' => ($index + 1) * 10,
                    'status' => StatusDefault::ACTIVE, // ($prayer['draft'] ?? false) ? StatusDefault::INACTIVE : StatusDefault::ACTIVE,
                ]);
                $row->save();
            }
        }
    }

    /**
     * @return array<string, array<int, array{slug: string, title: string, summary?: string, content: string, days?: array<int, int>, draft?: bool, replace?: bool}>>
     */
    protected function book(): array
    {
        return [
            PrayerCategoryEnum::ESSENTIAL->value => $this->essential(),
            PrayerCategoryEnum::MASS->value => $this->mass(),
            PrayerCategoryEnum::ROSARY->value => $this->rosary(),
            PrayerCategoryEnum::BENEDICTION->value => $this->benediction(),
            PrayerCategoryEnum::STATIONS->value => $this->stations(),
            PrayerCategoryEnum::PENANCE->value => $this->penance(),
            PrayerCategoryEnum::MARIAN->value => $this->marian(),
            PrayerCategoryEnum::DEVOTION->value => $this->devotion(),
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // EVERYDAY PRAYERS

    protected function essential(): array
    {
        return [
            [
                'slug' => 'sign-of-the-cross',
                'title' => 'The Sign of the Cross',
                'summary' => 'How every prayer begins and ends.',
                'content' => <<<'TXT'
                In the name of the Father, and of the Son, and of the Holy Spirit. Amen.
                TXT,
            ],
            [
                'slug' => 'our-father',
                'title' => 'Our Father',
                'summary' => 'The Lord\'s Prayer, taught by Jesus himself.',
                'content' => <<<'TXT'
                Our Father, who art in heaven,
                hallowed be thy name;
                thy kingdom come,
                thy will be done
                on earth as it is in heaven.
                Give us this day our daily bread,
                and forgive us our trespasses,
                as we forgive those who trespass against us;
                and lead us not into temptation,
                but deliver us from evil. Amen.
                TXT,
            ],
            [
                'slug' => 'hail-mary',
                'title' => 'Hail Mary',
                'summary' => 'The angel\'s greeting and the Church\'s plea.',
                'content' => <<<'TXT'
                Hail Mary, full of grace,
                the Lord is with thee.
                Blessed art thou among women,
                and blessed is the fruit of thy womb, Jesus.

                Holy Mary, Mother of God,
                pray for us sinners,
                now and at the hour of our death. Amen.
                TXT,
            ],
            [
                'slug' => 'glory-be',
                'title' => 'Glory Be',
                'summary' => 'The doxology, praising the Holy Trinity.',
                'content' => <<<'TXT'
                Glory be to the Father, and to the Son, and to the Holy Spirit.
                As it was in the beginning, is now, and ever shall be,
                world without end. Amen.
                TXT,
            ],
            [
                'slug' => 'apostles-creed',
                'title' => 'The Apostles\' Creed',
                'summary' => 'The faith of the Church in brief. Begins the Rosary, and may be said at Mass.',
                'content' => <<<'TXT'
                I believe in God,
                the Father almighty,
                Creator of heaven and earth,
                and in Jesus Christ, his only Son, our Lord,
                who was conceived by the Holy Spirit,
                born of the Virgin Mary,
                suffered under Pontius Pilate,
                was crucified, died and was buried;
                he descended into hell;
                on the third day he rose again from the dead;
                he ascended into heaven,
                and is seated at the right hand of God the Father almighty;
                from there he will come to judge the living and the dead.

                I believe in the Holy Spirit,
                the holy catholic Church,
                the communion of saints,
                the forgiveness of sins,
                the resurrection of the body,
                and life everlasting. Amen.
                TXT,
            ],
            [
                'slug' => 'morning-offering',
                'title' => 'Morning Offering',
                'summary' => 'Giving the whole day to God on waking.',
                'content' => <<<'TXT'
                O Jesus, through the Immaculate Heart of Mary,
                I offer you my prayers, works, joys and sufferings of this day,
                for all the intentions of your Sacred Heart,
                in union with the Holy Sacrifice of the Mass throughout the world,
                in reparation for my sins,
                for the intentions of all our associates,
                and in particular for the intentions of the Holy Father this month. Amen.
                TXT,
            ],
            [
                'slug' => 'prayer-to-guardian-angel',
                'title' => 'Prayer to the Guardian Angel',
                'summary' => 'Often the first prayer a child learns.',
                'content' => <<<'TXT'
                Angel of God, my guardian dear,
                to whom God's love commits me here,
                ever this day be at my side,
                to light and guard, to rule and guide. Amen.
                TXT,
            ],
            [
                'slug' => 'come-holy-spirit',
                'title' => 'Come, Holy Spirit',
                'summary' => 'Before study, a meeting, or any work begun.',
                'content' => <<<'TXT'
                Come, Holy Spirit, fill the hearts of your faithful
                and kindle in them the fire of your love.

                **V.** Send forth your Spirit and they shall be created.
                **R.** And you shall renew the face of the earth.

                Let us pray.
                O God, who by the light of the Holy Spirit
                did instruct the hearts of the faithful,
                grant that by the same Holy Spirit we may be truly wise
                and ever enjoy his consolations.
                Through Christ our Lord. Amen.
                TXT,
            ],
            [
                'slug' => 'grace-before-meals',
                'title' => 'Grace Before Meals',
                'content' => <<<'TXT'
                Bless us, O Lord, and these thy gifts,
                which we are about to receive from thy bounty,
                through Christ our Lord. Amen.
                TXT,
            ],
            [
                'slug' => 'grace-after-meals',
                'title' => 'Grace After Meals',
                'content' => <<<'TXT'
                We give thee thanks, almighty God,
                for all thy benefits,
                who livest and reignest for ever and ever. Amen.

                May the souls of the faithful departed,
                through the mercy of God, rest in peace. Amen.
                TXT,
            ],
            [
                'slug' => 'act-of-faith',
                'title' => 'Act of Faith',
                'content' => <<<'TXT'
                O my God, I firmly believe that you are one God in three divine Persons,
                Father, Son and Holy Spirit.
                I believe that your divine Son became man and died for our sins,
                and that he will come to judge the living and the dead.
                I believe these and all the truths which the holy Catholic Church teaches,
                because you have revealed them,
                who can neither deceive nor be deceived. Amen.
                TXT,
            ],
            [
                'slug' => 'act-of-hope',
                'title' => 'Act of Hope',
                'content' => <<<'TXT'
                O my God, relying on your almighty power and infinite mercy and promises,
                I hope to obtain pardon of my sins,
                the help of your grace, and life everlasting,
                through the merits of Jesus Christ, my Lord and Redeemer. Amen.
                TXT,
            ],
            [
                'slug' => 'act-of-love',
                'title' => 'Act of Love',
                'content' => <<<'TXT'
                O my God, I love you above all things,
                with my whole heart and soul,
                because you are all good and worthy of all love.
                I love my neighbour as myself for the love of you.
                I forgive all who have injured me,
                and ask pardon of all whom I have injured. Amen.
                TXT,
            ],
            [
                'slug' => 'eternal-rest',
                'title' => 'Eternal Rest',
                'summary' => 'For the faithful departed.',
                'content' => <<<'TXT'
                Eternal rest grant unto them, O Lord,
                and let perpetual light shine upon them.
                May they rest in peace. Amen.

                May their souls, and the souls of all the faithful departed,
                through the mercy of God, rest in peace. Amen.
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE ORDER OF MASS

    protected function mass(): array
    {
        return [
            [
                'slug' => 'mass-introductory-rites',
                'title' => 'Introductory Rites',
                'summary' => 'The Entrance, the Greeting, the Penitential Act, the Gloria and the Collect.',
                'content' => <<<'TXT'
                ## Entrance
                _The people stand as the priest and ministers process in. An entrance hymn or antiphon is sung._

                ## Greeting
                **Priest:** In the name of the Father, and of the Son, and of the Holy Spirit.
                **All:** Amen.

                **Priest:** The Lord be with you.
                **All:** And with your spirit.

                ## Penitential Act
                _The priest invites all to call to mind their sins. The Confiteor follows, beginning:_
                **All:** I confess to almighty God and to you, my brothers and sisters, that I have greatly sinned…

                **Priest:** May almighty God have mercy on us, forgive us our sins, and bring us to everlasting life.
                **All:** Amen.

                ## Kyrie
                Lord, have mercy. **Lord, have mercy.**
                Christ, have mercy. **Christ, have mercy.**
                Lord, have mercy. **Lord, have mercy.**

                ## Gloria
                _On Sundays outside Advent and Lent, and on solemnities and feasts, the Gloria is sung or said, beginning:_
                Glory to God in the highest, and on earth peace to people of good will…

                ## Collect
                _The priest says the opening prayer of the day._
                **All:** Amen.
                TXT,
            ],
            [
                'slug' => 'mass-liturgy-of-the-word',
                'title' => 'Liturgy of the Word',
                'summary' => 'The readings, the Psalm, the Gospel, the Homily, the Creed and the Prayer of the Faithful.',
                'content' => <<<'TXT'
                _The people sit for the readings._

                ## First Reading
                _At the end:_
                **Reader:** The word of the Lord.
                **All:** Thanks be to God.

                ## Responsorial Psalm
                _The people repeat the response after each verse._

                ## Second Reading
                _On Sundays and solemnities._
                **Reader:** The word of the Lord.
                **All:** Thanks be to God.

                ## Gospel Acclamation
                _All stand. Alleluia is sung, or in Lent another acclamation such as "Praise to you, Lord Jesus Christ, King of endless glory!"_

                ## Gospel
                **Deacon or Priest:** The Lord be with you.
                **All:** And with your spirit.
                **Deacon or Priest:** A reading from the holy Gospel according to N.
                **All:** Glory to you, O Lord.

                _At the end:_
                **Deacon or Priest:** The Gospel of the Lord.
                **All:** Praise to you, Lord Jesus Christ.

                ## Homily
                _All sit._

                ## Profession of Faith
                _On Sundays and solemnities all stand and profess the faith in the Nicene Creed, which begins "I believe in one God", or in the Apostles' Creed._

                ## Prayer of the Faithful
                _After each intention:_
                **Reader:** Lord, hear us.
                **All:** Lord, graciously hear us.
                TXT,
            ],
            [
                'slug' => 'mass-liturgy-of-the-eucharist',
                'title' => 'Liturgy of the Eucharist',
                'summary' => 'The Preparation of the Gifts and the Eucharistic Prayer.',
                'content' => <<<'TXT'
                ## Preparation of the Gifts
                _The offertory collection is taken and the gifts are brought forward. Where the prayers are said aloud:_
                **All:** Blessed be God for ever.

                **Priest:** Pray, brethren, that my sacrifice and yours may be acceptable to God, the almighty Father.
                **All:** May the Lord accept the sacrifice at your hands for the praise and glory of his name, for our good and the good of all his holy Church.

                ## Prayer over the Offerings
                **All:** Amen.

                ## Preface Dialogue
                **Priest:** The Lord be with you.
                **All:** And with your spirit.
                **Priest:** Lift up your hearts.
                **All:** We lift them up to the Lord.
                **Priest:** Let us give thanks to the Lord our God.
                **All:** It is right and just.

                ## Holy, Holy, Holy
                Holy, Holy, Holy Lord God of hosts.
                Heaven and earth are full of your glory.
                Hosanna in the highest.
                Blessed is he who comes in the name of the Lord.
                Hosanna in the highest.

                ## Eucharistic Prayer
                _All kneel. At the consecration the priest elevates the Host and the Chalice._

                ## The Mystery of Faith
                **Priest:** The mystery of faith.
                **All:** We proclaim your Death, O Lord, and profess your Resurrection until you come again.
                _or_ When we eat this Bread and drink this Cup, we proclaim your Death, O Lord, until you come again.
                _or_ Save us, Saviour of the world, for by your Cross and Resurrection you have set us free.

                ## Doxology and Great Amen
                **Priest:** Through him, and with him, and in him, O God, almighty Father, in the unity of the Holy Spirit, all glory and honour is yours, for ever and ever.
                **All:** Amen.
                TXT,
            ],
            [
                'slug' => 'mass-communion-rite',
                'title' => 'Communion Rite',
                'summary' => 'The Lord\'s Prayer, the Sign of Peace, the Lamb of God and Holy Communion.',
                'content' => <<<'TXT'
                ## The Lord's Prayer
                _All stand._
                **All:** Our Father, who art in heaven…

                _The priest prays that we be delivered from every evil. Then:_
                **All:** For the kingdom, the power and the glory are yours now and for ever.

                ## Sign of Peace
                **Priest:** The peace of the Lord be with you always.
                **All:** And with your spirit.
                _The people offer one another a sign of peace._

                ## Lamb of God
                Lamb of God, you take away the sins of the world, have mercy on us.
                Lamb of God, you take away the sins of the world, have mercy on us.
                Lamb of God, you take away the sins of the world, grant us peace.

                ## Invitation to Communion
                _All kneel._
                **Priest:** Behold the Lamb of God, behold him who takes away the sins of the world. Blessed are those called to the supper of the Lamb.
                **All:** Lord, I am not worthy that you should enter under my roof, but only say the word and my soul shall be healed.

                ## Holy Communion
                **Minister:** The Body of Christ.
                **Communicant:** Amen.

                _Those not receiving Holy Communion may come forward with arms crossed for a blessing, or make a spiritual communion in their place._

                ## Prayer after Communion
                **All:** Amen.
                TXT,
            ],
            [
                'slug' => 'mass-concluding-rites',
                'title' => 'Concluding Rites',
                'summary' => 'The announcements, the final Blessing and the Dismissal.',
                'content' => <<<'TXT'
                _Any parish announcements are made._

                ## Blessing
                **Priest:** The Lord be with you.
                **All:** And with your spirit.
                **Priest:** May almighty God bless you, the Father, and the Son, and the Holy Spirit.
                **All:** Amen.

                ## Dismissal
                **Deacon or Priest:** Go forth, the Mass is ended.
                _or_ Go and announce the Gospel of the Lord.
                _or_ Go in peace, glorifying the Lord by your life.
                _or_ Go in peace.
                **All:** Thanks be to God.
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE HOLY ROSARY

    protected function rosary(): array
    {
        return [
            [
                'slug' => 'how-to-pray-the-rosary',
                'title' => 'How to pray the Rosary',
                'summary' => 'The prayers in order, from the Creed to the Hail Holy Queen.',
                'content' => <<<'TXT'
                ## On the crucifix
                Make the Sign of the Cross and say the Apostles' Creed.

                ## On the first bead
                Say the Our Father.

                ## On the next three beads
                Say a Hail Mary on each, for an increase of faith, hope and charity, then the Glory Be.

                ## Each decade
                Announce the mystery, then say one Our Father, ten Hail Marys and one Glory Be, followed by the Fatima Prayer:

                O my Jesus, forgive us our sins,
                save us from the fires of hell;
                lead all souls to heaven,
                especially those most in need of thy mercy.

                ## After the five decades
                Say the Hail Holy Queen:

                Hail, holy Queen, Mother of mercy,
                our life, our sweetness and our hope.
                To thee do we cry, poor banished children of Eve;
                to thee do we send up our sighs,
                mourning and weeping in this valley of tears.
                Turn then, most gracious advocate,
                thine eyes of mercy toward us;
                and after this our exile,
                show unto us the blessed fruit of thy womb, Jesus.
                O clement, O loving, O sweet Virgin Mary.

                **V.** Pray for us, O holy Mother of God.
                **R.** That we may be made worthy of the promises of Christ.

                ## Closing prayer
                Let us pray.
                O God, whose only-begotten Son,
                by his life, death and resurrection,
                has purchased for us the rewards of eternal life;
                grant, we beseech thee,
                that meditating upon these mysteries of the most holy Rosary of the Blessed Virgin Mary,
                we may imitate what they contain and obtain what they promise,
                through the same Christ our Lord. Amen.

                ## Which mysteries today
                Monday and Saturday: the Joyful Mysteries.
                Tuesday and Friday: the Sorrowful Mysteries.
                Wednesday and Sunday: the Glorious Mysteries.
                Thursday: the Luminous Mysteries.

                _Many keep the Joyful Mysteries on the Sundays of Advent and Christmastide, and the Sorrowful Mysteries on the Sundays of Lent._
                TXT,
            ],
            [
                'slug' => 'joyful-mysteries',
                'title' => 'The Joyful Mysteries',
                'summary' => 'The Incarnation and the childhood of Jesus.',
                'days' => [1, 6],
                'content' => <<<'TXT'
                ## 1. The Annunciation
                The angel Gabriel announces to Mary that she will be the Mother of God.
                _Fruit of the mystery: humility._

                ## 2. The Visitation
                Mary visits her cousin Elizabeth.
                _Fruit of the mystery: love of neighbour._

                ## 3. The Nativity
                Jesus is born in Bethlehem.
                _Fruit of the mystery: poverty of spirit._

                ## 4. The Presentation in the Temple
                Mary and Joseph present the child Jesus in the Temple.
                _Fruit of the mystery: obedience._

                ## 5. The Finding of Jesus in the Temple
                After three days, Jesus is found among the teachers in the Temple.
                _Fruit of the mystery: joy in finding Jesus._
                TXT,
            ],
            [
                'slug' => 'sorrowful-mysteries',
                'title' => 'The Sorrowful Mysteries',
                'summary' => 'The Passion and Death of our Lord.',
                'days' => [2, 5],
                'content' => <<<'TXT'
                ## 1. The Agony in the Garden
                Jesus prays in Gethsemane on the night before he dies.
                _Fruit of the mystery: sorrow for sin._

                ## 2. The Scourging at the Pillar
                Jesus is bound and scourged.
                _Fruit of the mystery: purity._

                ## 3. The Crowning with Thorns
                Soldiers mock Jesus and crown him with thorns.
                _Fruit of the mystery: courage._

                ## 4. The Carrying of the Cross
                Jesus carries his Cross to Calvary.
                _Fruit of the mystery: patience._

                ## 5. The Crucifixion
                Jesus is nailed to the Cross and dies for our sins.
                _Fruit of the mystery: perseverance._
                TXT,
            ],
            [
                'slug' => 'glorious-mysteries',
                'title' => 'The Glorious Mysteries',
                'summary' => 'The Resurrection and the glory to come.',
                'days' => [3, 0],
                'content' => <<<'TXT'
                ## 1. The Resurrection
                Jesus rises from the dead on the third day.
                _Fruit of the mystery: faith._

                ## 2. The Ascension
                Jesus ascends into heaven forty days after Easter.
                _Fruit of the mystery: hope._

                ## 3. The Descent of the Holy Spirit
                The Holy Spirit comes upon Mary and the Apostles at Pentecost.
                _Fruit of the mystery: love of God._

                ## 4. The Assumption
                Mary is taken up body and soul into heaven.
                _Fruit of the mystery: grace of a happy death._

                ## 5. The Coronation of Mary
                Mary is crowned Queen of heaven and earth.
                _Fruit of the mystery: trust in Mary's intercession._
                TXT,
            ],
            [
                'slug' => 'luminous-mysteries',
                'title' => 'The Luminous Mysteries',
                'summary' => 'The public ministry of Jesus, the Mysteries of Light.',
                'days' => [4],
                'content' => <<<'TXT'
                ## 1. The Baptism of Jesus in the Jordan
                The Father's voice declares Jesus his beloved Son.
                _Fruit of the mystery: openness to the Holy Spirit._

                ## 2. The Wedding at Cana
                At Mary's word, Jesus turns water into wine.
                _Fruit of the mystery: to Jesus through Mary._

                ## 3. The Proclamation of the Kingdom
                Jesus calls all to repentance and faith.
                _Fruit of the mystery: repentance and trust in God._

                ## 4. The Transfiguration
                Jesus is transfigured in glory on the mountain.
                _Fruit of the mystery: desire for holiness._

                ## 5. The Institution of the Eucharist
                At the Last Supper Jesus gives us his Body and Blood.
                _Fruit of the mystery: adoration._
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // BENEDICTION

    protected function benediction(): array
    {
        return [
            [
                'slug' => 'order-of-benediction',
                'title' => 'Order of Benediction',
                'summary' => 'Exposition, adoration and the blessing with the Most Blessed Sacrament.',
                'content' => <<<'TXT'
                ## Exposition
                _The priest or deacon places the Blessed Sacrament in the monstrance on the altar. All kneel while O Salutaris Hostia or another Eucharistic hymn is sung, and the Sacrament is incensed._

                ## Adoration
                _A time of silent prayer, with readings, prayers or hymns as the parish keeps them._

                ## Benediction
                _Tantum Ergo is sung, and the Sacrament is incensed again. Then:_

                **V.** You have given them bread from heaven.
                **R.** Having within it all sweetness.

                Let us pray.
                O God, who in this wonderful Sacrament
                left us a memorial of your Passion,
                grant us, we pray, so to revere the sacred mysteries of your Body and Blood
                that we may always experience in ourselves the fruits of your redemption.
                Who live and reign for ever and ever.
                **R.** Amen.

                _The priest or deacon blesses the people with the Blessed Sacrament in silence._

                ## Reposition
                _The Divine Praises are said, and the Sacrament is returned to the tabernacle while a hymn such as "O Sacrament most holy" is sung:_

                O Sacrament most holy, O Sacrament divine,
                all praise and all thanksgiving be every moment thine.
                TXT,
            ],
            [
                'slug' => 'o-salutaris-hostia',
                'title' => 'O Salutaris Hostia',
                'summary' => 'Sung at the Exposition. Latin, with the English of Edward Caswall.',
                'content' => <<<'TXT'
                O salutaris Hostia,
                Quae caeli pandis ostium:
                Bella premunt hostilia,
                Da robur, fer auxilium.

                Uni trinoque Domino
                Sit sempiterna gloria,
                Qui vitam sine termino
                Nobis donet in patria. Amen.

                ## In English
                O saving Victim, opening wide
                the gate of heaven to man below;
                our foes press on from every side;
                thine aid supply, thy strength bestow.

                To thy great name be endless praise,
                immortal Godhead, One in Three;
                O grant us endless length of days
                in our true native land with thee. Amen.
                TXT,
            ],
            [
                'slug' => 'tantum-ergo',
                'title' => 'Tantum Ergo',
                'summary' => 'Sung before the blessing. St Thomas Aquinas, with the English of Edward Caswall.',
                'content' => <<<'TXT'
                Tantum ergo Sacramentum
                Veneremur cernui:
                Et antiquum documentum
                Novo cedat ritui:
                Praestet fides supplementum
                Sensuum defectui.

                Genitori, Genitoque
                Laus et iubilatio,
                Salus, honor, virtus quoque
                Sit et benedictio:
                Procedenti ab utroque
                Compar sit laudatio. Amen.

                ## In English
                Down in adoration falling,
                lo! the sacred Host we hail;
                lo! o'er ancient forms departing,
                newer rites of grace prevail;
                faith for all defects supplying,
                where the feeble senses fail.

                To the everlasting Father,
                and the Son who reigns on high,
                with the Holy Ghost proceeding
                forth from each eternally,
                be salvation, honour, blessing,
                might and endless majesty. Amen.
                TXT,
            ],
            [
                'slug' => 'divine-praises',
                'title' => 'The Divine Praises',
                'summary' => 'Said after the blessing, each line repeated by the people.',
                'content' => <<<'TXT'
                Blessed be God.
                Blessed be his holy Name.
                Blessed be Jesus Christ, true God and true Man.
                Blessed be the Name of Jesus.
                Blessed be his most Sacred Heart.
                Blessed be his most Precious Blood.
                Blessed be Jesus in the most holy Sacrament of the Altar.
                Blessed be the Holy Spirit, the Paraclete.
                Blessed be the great Mother of God, Mary most holy.
                Blessed be her holy and Immaculate Conception.
                Blessed be her glorious Assumption.
                Blessed be the name of Mary, Virgin and Mother.
                Blessed be Saint Joseph, her most chaste spouse.
                Blessed be God in his Angels and in his Saints.
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // STATIONS OF THE CROSS

    /**
     * The parish's own Way of the Cross: Christ speaks, man responds, at each
     * of the fourteen stations, with a verse of the Stabat Mater between them.
     * An introduction, the fourteen stations as a page each - so the Way can
     * be followed one step at a time - and the conclusion with the blessing.
     *
     * Marked 'replace': this is the text the parish prays, so a re-seed brings
     * an older seeded version up to it. A row whose title and body already
     * match is left untouched.
     */
    protected function stations(): array
    {
        $stations = [
            1 => [
                'title' => 'Jesus is condemned to death',
                'reading' => 'John 19:12-16',
                'text' => 'Pilate sought to release him, but the Jews cried out, "If you release this man, you are not Caesar\'s friend; everyone who makes himself a king sets himself against Caesar." When Pilate heard these words, he brought Jesus out and said to the Jews, "Here is your King!" They cried out, "Away with him, away with him, crucify him!" Pilate said to them, "Shall I crucify your King?" The chief priests answered, "We have no king but Caesar!" Then he handed him over to them to be crucified.',
                'christ' => 'In Pilate\'s hands, my friend, I see my Father\'s will. It is true that Pilate is unjust, but he is the lawful governor and he has power over me; and so the Son of God obeys a son of man. If I will bow to Pilate\'s rule, because this is my Father\'s will, can you refuse obedience to those whom I have placed over you?',
                'man' => 'Lord Jesus, obedience cost you your life for me; it costs me an act of will - no more. And yet, how hard it is for me to bend. Remove the blinders from my eyes, that I may see that it is you whom I obey in all who govern me. Lord, it is you.',
                'plea' => ['Have mercy on us, O Lord!', 'Have mercy on us.'],
                'hymn' => "Through her heart his sorrow sharing,\nall his bitter anguish bearing,\nnow at length the sword had passed.",
            ],
            2 => [
                'title' => 'Jesus takes his Cross',
                'reading' => 'John 19:17',
                'text' => 'So they took Jesus, and he went out, bearing his own cross, to the place of a skull, which is called in Hebrew Golgotha.',
                'christ' => 'This cross, this chunk of tree, is what my Father chose for me. The crosses you must bear are largely products of your daily life: your weakness, dissatisfaction, insufficiency. And yet my Father, your Father, chose them too, for you. Receive them from his hands.',
                'man' => 'Lord Jesus, I take my daily cross. I welcome the monotony, discomfort of all kinds, my disappointments, tensions, setbacks, cares, worries - all of them. I accept them. Remind me often that in carrying my cross, I am carrying yours with you.',
                'plea' => ['Grant us your help, O Lord!', 'Grant us your help.'],
                'hymn' => "Oh, how sad and sore distressed\nwas that Mother highly blessed\nof the sole-begotten One!",
            ],
            3 => [
                'title' => 'Jesus falls the first time',
                'reading' => 'Isaiah 50:5-7',
                'text' => 'The Lord God has opened my ear, and I was not rebellious, I turned not backward. I gave my back to the smiters, and my cheeks to those who pulled out the beard; I hid not my face from shame and spitting. For the Lord God helps me; therefore I have not been confounded.',
                'christ' => 'The God who made the universe and holds it in existence, the God who directs the movement of the cosmos - this God is, as man, too weak to bear a piece of timber. That is the will of my Father; I could not be your model otherwise. If you would be my follower, you also must accept without complaint your human limitations.',
                'man' => 'Lord Jesus, how can I refuse? I willingly accept my weakness, irritation and my moods, my headaches and fatigue, my difficulties in work and at home, all my defects of body, mind and soul. These "handicaps" of my humanity are your will for me; I accept them gladly. After your fall you picked yourself up - now pick me up, Lord.',
                'plea' => ['Grant us your help, O Lord!', 'Grant us your help.'],
                'hymn' => "Christ above in torment hangs;\nshe beneath beholds the pangs\nof her dying, glorious Son.",
            ],
            4 => [
                'title' => 'Jesus meets his Mother',
                'reading' => 'Luke 2:34-35',
                'text' => '"Behold, this child is set for the fall and rising of many in Israel, and for a sign that is spoken against; and a sword will pierce through your own soul also, that thoughts out of many hearts may be revealed."',
                'christ' => 'My mother sees me whipped. She sees me kicked and driven like a beast. She sees me disgraced. But she does not utter a word of protest or complaint. She shares my martyrdom.',
                'man' => 'Lord Jesus, it is harder to watch the pains of those we love than to bear our own. To carry my cross after you, I too must stand and watch the sufferings of my dear ones. I must watch the poverty of my people - their tattered clothes, malnutrition, no water, no electricity, and what is more, little hope for the future. And I must let them watch mine too. I do believe that for those who love you, all things work together unto good. They must.',
                'plea' => ['Come to our aid, O Lord!', 'Come to our aid.'],
                'hymn' => "Is there one who would not weep,\nwhelmed in miseries so deep,\nChrist's dear Mother to behold?",
            ],
            5 => [
                'title' => 'Simon helps Jesus to carry his Cross',
                'reading' => 'Mark 15:21',
                'text' => 'And they compelled a passer-by, Simon of Cyrene, who was coming in from the country, the father of Alexander and Rufus, to carry his cross.',
                'christ' => 'I am physically weak; I can no longer bear the cross alone. So they compel Simon to help me, and indeed he helps me. Why not you too? Lift the burden from another\'s back. Each time you do that, you lift the cross\'s awful weight that crushes me.',
                'man' => 'Lord, make me realise that each time I pick up an object off the floor, assist my colleagues in some small task, each time I lend my hand in any way - it matters not to whom - my name is Simon, and the kindness I extend to them I really give to you.',
                'plea' => ['Have mercy on us, O Lord!', 'Have mercy on us.'],
                'hymn' => "Can the human heart refrain\nfrom partaking in her pain,\nin that Mother's pain untold?",
            ],
            6 => [
                'title' => 'Veronica wipes the face of Jesus',
                'reading' => 'Isaiah 53:1-3',
                'text' => 'Who has believed what we have heard? And to whom has the arm of the Lord been revealed? For he grew up before him like a young plant, and like a root out of dry ground; he had no form or comeliness that we should look at him, and no beauty that we should desire him. He was despised and rejected by men; a man of sorrows, and acquainted with grief; and as one from whom men hide their faces he was despised, and we esteemed him not.',
                'christ' => 'Can you be brave enough to wipe my bloody face? "Where is your face?" you may ask me. And I will answer: "Everywhere." At home whenever eyes fill up with tears; at work when tensions rise; in the classroom, on playgrounds, in the remote and dirty villages, the courts, the hospitals, the jails - wherever suffering exists, my face is there, and there I look for you to wipe away my blood and tears.',
                'man' => 'Lord, this is hard. It needs courage and self-sacrifice; it is an uncomfortable job. But I will not run away from it. Come and act in me - and not in me alone, but in all men - so that we may reveal not your bloody but your glorious face on earth.',
                'plea' => ['Have mercy on us, O Lord!', 'Have mercy on us.'],
                'hymn' => "Bruised, derided, cursed, defiled,\nshe beheld her tender Child\nall with bloody scourges rent.",
            ],
            7 => [
                'title' => 'Jesus falls again',
                'reading' => 'Isaiah 53:4-6',
                'text' => 'Surely he has borne our griefs and carried our sorrows; yet we esteemed him stricken, smitten by God, and afflicted. But he was wounded for our transgressions, he was bruised for our iniquities; upon him was the chastisement that made us whole, and with his stripes we are healed. All we like sheep have gone astray; we have turned every one to his own way; and the Lord has laid on him the iniquity of us all.',
                'christ' => 'This seventh step, my child, is one that tests your will. From this fall learn to persevere in doing good. Never say, "I can\'t go on." Come to me and I will give you rest. Trust me and carry on.',
                'man' => 'Difficulties remain difficult, Lord! When failure presses heavily on me and I am desolate and discouraged, stretch out your hand to lift me up. Alone, there is nothing I can do. With you, I can do all things - I will.',
                'plea' => ['Come to our aid, O Lord!', 'Come to our aid.'],
                'hymn' => "For the sins of his own nation\nsaw him hang in desolation,\ntill his spirit forth he sent.",
            ],
            8 => [
                'title' => 'Jesus consoles the women',
                'reading' => 'Luke 23:27-31',
                'text' => 'And there followed him a great multitude of the people, and of women who bewailed and lamented him. But Jesus turning to them said, "Daughters of Jerusalem, do not weep for me, but weep for yourselves and for your children. For behold, the days are coming when they will say, \'Blessed are the barren, and the wombs that never bore, and the breasts that never gave suck!\' Then they will begin to say to the mountains, \'Fall on us\'; and to the hills, \'Cover us.\' For if they do this when the wood is green, what will happen when it is dry?"',
                'christ' => 'How often have I longed to gather my children into one communion with me! But they refused, and now these women weep for me. I mourn for them and the sorrows that will come. My dear child, you can really be more gentle; you too can be kind.',
                'man' => 'Lord, teach me, help me to learn. When I would snap at those who hurt me with their ridicule, those who misunderstand me, those whom I think hinder my progress with some misguided helpfulness, those who intrude upon my privacy, those who restrict my freedom and liberty - then help me curb my tongue. May gentleness become my cloak.',
                'plea' => ['Have mercy on us, O Lord!', 'Have mercy on us.'],
                'hymn' => "O thou Mother, fount of love,\ntouch my spirit from above,\nmake my heart with thine accord.",
            ],
            9 => [
                'title' => 'Jesus falls the third time',
                'reading' => 'Isaiah 53:8-10',
                'text' => 'By oppression and judgement he was taken away; and as for his generation, who considered that he was cut off out of the land of the living, stricken for the transgression of my people? And they made his grave with the wicked and with a rich man in his death, although he had done no violence, and there was no deceit in his mouth. Yet it was the will of the Lord to bruise him; he has put him to grief; when he makes himself an offering for sin, he shall see his offspring, he shall prolong his days; the will of the Lord shall prosper in his hand.',
                'christ' => 'I have fallen down again, completely drained of strength. My body cannot move, and yet my will is mine - and so is yours. My child, this one thing is certain: your body may be broken, but no force on earth and none in hell can take away your will. Your will is yours.',
                'man' => 'My Lord, after a moment\'s rest you took off again and staggered on. I can do the same, because my will is mine. When all my strength is gone, and guilt and self-reproach press me to earth and seem to hold me fast, when I am pressed down by the thought that I am of a fallen race, protect me from the sin of Judas; save me from despair. Lord, never let me feel that any sin of mine is greater than your love. No matter what my past has been, I can begin anew.',
                'plea' => ['Have mercy on us, O Lord!', 'Have mercy on us.'],
                'hymn' => "Make me feel as thou hast felt;\nmake my soul to glow and melt\nwith the love of Christ my Lord.",
            ],
            10 => [
                'title' => 'Jesus is stripped',
                'reading' => 'John 19:23-24',
                'text' => 'When the soldiers had crucified Jesus they took his garments and made four parts, one for each soldier; also his tunic. But the tunic was without seam, woven from top to bottom; so they said to one another, "Let us not tear it, but cast lots for it to see whose it shall be." This was to fulfil the scripture, "They parted my garments among them, and for my clothing they cast lots."',
                'christ' => 'Behold the poorest king that ever lived. Before the creatures of my own hand I stand stripped. The cross, my deathbed, is not even my own. Possessing nothing, I own all - I own my Father\'s love. You too own everything; so do not worry about your food, your clothes and your life.',
                'man' => 'Lord, strip me of the craving for prestige, position, wealth and privileges. Root out of me all traces of envy of my neighbour who has more than I. Release me from the vice of pride, my longing to exalt myself; teach me that there is something called humility. May I be poor in spirit, Lord.',
                'plea' => ['Come to our aid, O Lord!', 'Come to our aid.'],
                'hymn' => "Holy Mother, pierce me through;\nin my heart each wound renew\nof my Saviour crucified.",
            ],
            11 => [
                'title' => 'Jesus is crucified',
                'reading' => 'John 19:18-19',
                'text' => 'There they crucified him, and with him two others, one on either side, and Jesus between them. Pilate also wrote a title and put it on the cross; it read, "Jesus of Nazareth, the King of the Jews."',
                'christ' => 'My executioners pressed the nail into my hand until it stabbed my flesh. Then a heavy hammer-blow smashed, and pain exploded like a bomb of fire in my brain. Then they seized my other arm, and my legs, and each time agony again exploded - all for you.',
                'man' => 'My God, am I worth all this? What can I give you in return? Here and now I accept, for the rest of my life, whatever sickness, torment or agony will come to me. You suffered to be my Redeemer; I will suffer to be a co-redeemer of my fellow men.',
                'plea' => ['Give us your help, O Lord!', 'Give us your help.'],
                'hymn' => "Let me share with thee his pain,\nwho for all my sins was slain,\nwho for me in torments died.",
            ],
            12 => [
                'title' => 'Jesus dies',
                'rubric' => 'All kneel silently for a moment.',
                'reading' => 'John 19:28-30',
                'text' => 'That the scripture might be fulfilled, Jesus said, "I thirst." A bowl full of vinegar stood there; so they put a sponge full of the vinegar on hyssop and held it to his mouth. When Jesus had received the vinegar, he said, "It is finished"; and he bowed his head and gave up his spirit.',
                'christ' => 'Now the cross has become a pulpit. Listen to the good news I proclaim from it: "Father, forgive them." "You will be with me in paradise." "There is your mother; there, your son." "I thirst." "It is complete."',
                'man' => 'Lord Jesus, what can I say or do? I offer you my death. I accept now the time and kind of death in store for me. I offer you my death for my own sins and for those of all my fellow men.',
                'plea' => ['Forgive us our sins, O Lord!', 'Forgive us our sins.'],
                'hymn' => "Let me mingle tears with thee,\nmourning him who mourned for me,\nall the days that I may live.",
            ],
            13 => [
                'title' => 'Jesus is taken down from the Cross',
                'reading' => 'John 19:38-39',
                'text' => 'After this Joseph of Arimathea, who was a disciple of Jesus, but secretly, for fear of the Jews, asked Pilate that he might take away the body of Jesus, and Pilate gave him leave. So he came and took away his body. Nicodemus also, who had at first come to him by night, came bringing a mixture of myrrh and aloes, about a hundred pounds\' weight.',
                'christ' => 'The sacrifice is done. Yes, my Mass is complete - but not my mother\'s, and not yours. Those you love will part from you, and grief will come to you. You too will die one day - a day you do not know. Are you prepared for it?',
                'man' => 'Lord, help me to accept the partings that must come: from friends who go away, and most of all from my dear ones when you call them to eternal life. Help me to get ready, so that the day, whenever it comes, will not be a shock to me.',
                'plea' => ['Have mercy on us, O Lord!', 'Have mercy on us.'],
                'hymn' => "By the cross with thee to stay,\nthere with thee to weep and pray,\nis all I ask of thee to give.",
            ],
            14 => [
                'title' => 'Jesus is buried',
                'reading' => 'John 19:40-42',
                'text' => 'They took the body of Jesus, and bound it in linen cloths with the spices, as is the burial custom of the Jews. Now in the place where he was crucified there was a garden, and in the garden a new tomb where no one had ever been laid. So because of the Jewish day of Preparation, as the tomb was close at hand, they laid Jesus there.',
                'christ' => 'So ends my mortal life. But now another life begins - for Mary and for Magdalene, for Peter and John, for you. My work as man is done; my work within and through the Church must now commence. I look to you. You are my friend; you are my apostle.',
                'man' => 'Lord Jesus, it is hard to be your apostle; the demands are great. You have completed your work; what is left is mine, that of my fellow men, that of your Church. The teachings you could not impart, let me impart. The sufferings you could not bear, let me bear. The work of love you could not do in your short life on earth, let me do - all through you, for you are all in all.',
                'plea' => ['Come to our aid, O Lord!', 'Come to our aid.'],
                'hymn' => "While my body here decays,\nmay my soul thy goodness praise,\nsafe in paradise with thee. Amen.",
            ],
        ];

        $roman = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV'];

        $prayers = [[
            'slug' => 'stations-of-the-cross-opening',
            'title' => 'Stations of the Cross: Introduction',
            'summary' => 'How the Way of the Cross begins: Christ speaks, and man responds.',
            'replace' => true,
            'content' => <<<'TXT'
            _The Stations are fourteen moments of the Passion, prayed station by station around the church - especially on the Fridays of Lent and on Good Friday. At each station the leader announces it and all genuflect at the versicle._

            In the name of the Father, and of the Son, and of the Holy Spirit. Amen.

            ## Christ speaks
            These fourteen steps you are about to walk, you do not take alone. I am with you; we are truly one. And therefore my way of the cross, two thousand years ago, and your own "way" now are also one. Yet there is a difference: my life was incomplete until I crowned it with my death. Your fourteen steps will not be complete until you crown them with your life.

            ## Man responds
            My Lord Jesus Christ, you walked this road of suffering even to your death. You did this for me, and yet I have so often failed to love you by my sins. Now I want to love you with all my heart and to turn away from everything that offends you. Pardon me, my God. Allow me to follow you on this journey. You went out to die for love of me; give me the courage and the faith to be able to die for love of you whenever the right time comes. I want to live and die always united to you. Amen.

            ## Hymn
            At the Cross her station keeping,
            stood the mournful Mother weeping,
            close to Jesus to the last.
            TXT,
        ]];

        foreach ($stations as $number => $station) {
            [$versicle, $response] = $station['plea'];
            $rubric = isset($station['rubric']) ? "_{$station['rubric']}_\n\n" : '';

            $prayers[] = [
                'slug' => "station-{$number}",
                'title' => "Station {$roman[$number]}: {$station['title']}",
                'replace' => true,
                'content' => <<<TXT
                {$rubric}**V.** We adore you, O Christ, and we praise you.
                **R.** Because by your holy Cross you have redeemed the world.

                ## Reading: {$station['reading']}
                {$station['text']}

                ## Christ speaks
                {$station['christ']}

                ## Man responds
                {$station['man']}

                **V.** {$versicle}
                **R.** {$response}

                ## Hymn
                {$station['hymn']}
                TXT,
            ];
        }

        $prayers[] = [
            'slug' => 'stations-of-the-cross-closing',
            'title' => 'Stations of the Cross: Conclusion and blessing',
            'replace' => true,
            'content' => <<<'TXT'
            ## Christ speaks
            You remember what I told you at the beginning, when you joined me on the way of my cross? I said: "My life was incomplete until I crowned it with my death. Your fourteen steps will not be complete until you crown them with your life." Accept each moment that comes to you with faith and trust. All that happens to you has my mark on it. Seek me not in faraway places; I am very close to you. Your home, your working place, the streets, the markets, the playgrounds - these are altars where you offer love, and I am there with you. I want you to live your life. So now, take up your cross and follow me.

            ## Prayer before a Crucifix
            O good and gentle Jesus, before thy face I humbly kneel, and with the greatest fervour of spirit I beg and beseech thee to implant firmly into my heart lively sentiments of faith, hope and charity, true contrition for my sins, and a firm purpose of amendment; while I meditate on thy five most precious wounds, having ever before my eyes the words of David the prophet concerning thee, my Jesus: "They have pierced my hands and my feet; they have numbered all my bones."

            ## Parce Domine
            **V.** Parce, Domine,
            **R.** parce populo tuo: ne in aeternum irascaris nobis. _(three times)_

            Pie Jesu Domine, dona eis requiem sempiternam.

            Jube, Domine, benedicere.

            ## The blessing
            May our Lord Jesus Christ, who was scourged for our sake, who carried his cross, and who was crucified for our sake, bless us in the name of the Father, and of the Son, and of the Holy Spirit.
            **Amen.**
            TXT,
        ];

        return $prayers;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // CONFESSION & CONTRITION

    protected function penance(): array
    {
        return [
            [
                'slug' => 'act-of-contrition',
                'title' => 'Act of Contrition',
                'summary' => 'Said in confession before absolution, and every night before sleep.',
                'content' => <<<'TXT'
                O my God, I am heartily sorry for having offended thee,
                and I detest all my sins
                because I dread the loss of heaven and the pains of hell;
                but most of all because they offend thee, my God,
                who art all good and deserving of all my love.
                I firmly resolve, with the help of thy grace,
                to confess my sins, to do penance,
                and to amend my life. Amen.
                TXT,
            ],
            [
                'slug' => 'act-of-contrition-short',
                'title' => 'Act of Contrition (short form)',
                'summary' => 'A shorter form, easy for children to learn.',
                'content' => <<<'TXT'
                O my God, because you are so good,
                I am very sorry that I have sinned against you,
                and by the help of your grace
                I will try not to sin again. Amen.
                TXT,
            ],
            [
                'slug' => 'how-to-go-to-confession',
                'title' => 'How to go to Confession',
                'summary' => 'The Sacrament of Reconciliation, step by step.',
                'content' => <<<'TXT'
                ## Before
                Pray to the Holy Spirit for light, and examine your conscience honestly.

                ## In the confessional
                Make the Sign of the Cross with the priest, and say:
                "Bless me, Father, for I have sinned. It has been … since my last confession."

                Confess your sins simply and honestly - all mortal sins by kind and number, and any venial sins you wish to confess.

                Listen to the priest's counsel and accept the penance he gives.

                Pray an Act of Contrition when the priest asks you to.

                The priest gives absolution. Answer: **Amen.**

                **Priest:** Give thanks to the Lord, for he is good.
                **Penitent:** His mercy endures for ever.

                ## After
                Do your penance as soon as you can, and thank God for his mercy.
                TXT,
            ],
            [
                'slug' => 'examination-of-conscience',
                'title' => 'Examination of Conscience',
                'summary' => 'Questions on the Ten Commandments, to prepare for confession.',
                'content' => <<<'TXT'
                _Begin by asking the Holy Spirit to help you see your sins clearly and to be truly sorry for them._

                ## 1. I am the Lord your God; you shall not have strange gods before me
                Have I neglected prayer? Have I put money, work or pleasure before God? Have I consulted fortune-tellers, native doctors or charms, or doubted the faith?

                ## 2. You shall not take the name of the Lord your God in vain
                Have I used God's name carelessly or in anger? Have I sworn falsely or broken a promise made to God?

                ## 3. Remember to keep holy the Lord's Day
                Have I missed Mass on Sundays or holy days of obligation through my own fault? Have I come late or left early without reason?

                ## 4. Honour your father and your mother
                Have I disobeyed or disrespected my parents? Have I neglected my duties to my spouse, my children or the elderly in my care?

                ## 5. You shall not kill
                Have I harmed anyone in body or in spirit? Have I held hatred, refused to forgive, or encouraged abortion? Have I abused drink or drugs?

                ## 6. You shall not commit adultery
                Have I been unfaithful in thought, word or deed? Have I looked at impure material, or led others into sin?

                ## 7. You shall not steal
                Have I taken what is not mine, cheated, or failed to pay a just debt? Have I been dishonest in my work?

                ## 8. You shall not bear false witness against your neighbour
                Have I lied, gossiped, or damaged someone's good name? Have I judged others rashly?

                ## 9. You shall not covet your neighbour's wife
                Have I entertained impure desires for another person's spouse?

                ## 10. You shall not covet your neighbour's goods
                Have I been envious or greedy? Have I been content with what God has given me?

                ## The precepts of the Church
                Have I received Holy Communion at least once in the Easter season, confessed at least once a year, kept the days of fasting and abstinence, and helped to provide for the needs of the Church?
                TXT,
            ],
            [
                'slug' => 'examination-of-conscience-children',
                'title' => 'Examination of Conscience for Children',
                'summary' => 'Simple questions for children preparing for their First Confession and after.',
                'draft' => true,
                'content' => <<<'TXT'
                _Ask Jesus to help you remember the times you did not love him and other people as you should. He loves you and is waiting to forgive you._

                ## Loving God
                Did I forget to say my prayers in the morning and at night?
                Did I miss Mass on Sunday through my own fault, or play and talk during Mass?
                Did I use God's name or Jesus' name when I was angry or joking?

                ## At home
                Did I disobey my father, my mother or the people who look after me?
                Was I rude to them, or did I sulk when I was told to do something?
                Did I refuse to help with my work at home?
                Did I quarrel or fight with my brothers and sisters?

                ## At school and with friends
                Did I fight, hit or bully anyone, or call people bad names?
                Did I leave someone out on purpose to make them feel sad?
                Did I cheat in my class work or in a test?
                Did I stay angry with someone and refuse to make peace?

                ## Telling the truth
                Did I tell lies, or blame someone else for what I did?
                Did I say unkind things about people behind their back?

                ## Other people's things
                Did I take something that was not mine, even something small?
                Did I spoil or damage other people's things and not say so?
                Was I jealous of what other children have?

                ## After
                _Tell the priest what you remember, then say the Act of Contrition. Do not be afraid - the priest is there to give you God's forgiveness._
                TXT,
            ],
            [
                'slug' => 'examination-of-conscience-young-people',
                'title' => 'Examination of Conscience for Young People',
                'summary' => 'For teenagers and students - school, friends, phones and growing in faith.',
                'draft' => true,
                'content' => <<<'TXT'
                _Come, Holy Spirit, show me honestly where I have turned away from God, and give me the courage to change._

                ## God and my faith
                Have I neglected prayer, or prayed only when I wanted something?
                Have I missed Sunday Mass through my own fault, or been on my phone during Mass?
                Have I been ashamed to be known as a Catholic, or mocked the faith to fit in?
                Have I gone to fortune-tellers, used charms, or joined anything that goes against the faith?

                ## Home and family
                Have I disobeyed or disrespected my parents or guardians, or lied to them about where I was?
                Have I been unhelpful at home, or treated my brothers and sisters badly?

                ## School and work
                Have I cheated in tests or exams, or helped others to cheat?
                Have I been lazy with my studies, or wasted the money spent on my education?
                Have I disrespected my teachers or lecturers?

                ## Friends and others
                Have I bullied anyone, in person or online?
                Have I gossiped, spread rumours, or shared things that hurt someone's name?
                Have I joined a cult or a gang, or encouraged violence?
                Have I held a grudge and refused to forgive?

                ## My body and purity
                Have I looked at pornography or impure material?
                Have I been impure alone or with another person?
                Have I dressed, spoken or acted in a way meant to lead others into sin?
                Have I taken drugs, abused alcohol, or harmed my own body?

                ## Honesty and money
                Have I stolen, or kept something that was not mine?
                Have I taken part in fraud or internet scams, or used money gained that way?
                Have I lied to get out of trouble or to look better than I am?

                ## After
                _Confess what you have found, holding nothing back out of fear or shame. God already knows, and he is waiting to forgive._
                TXT,
            ],
            [
                'slug' => 'examination-of-conscience-married',
                'title' => 'Examination of Conscience for Married People',
                'summary' => 'For husbands, wives and parents - marriage, children and the home.',
                'draft' => true,
                'content' => <<<'TXT'
                _Lord, you called us to love one another as you have loved us. Show me where I have failed in that love._

                ## God in our home
                Have I neglected prayer, alone and as a family?
                Have I missed Sunday Mass through my own fault, or let my family miss it?
                Have I put work, money or the opinion of others before God?
                Have I gone to native doctors, or used charms for protection, for children or for success?

                ## My spouse
                Have I been unfaithful in thought, word or deed?
                Have I looked at pornography, or kept company that leads to infidelity?
                Have I been harsh, violent or cruel to my spouse, by word or by hand?
                Have I refused to forgive, held grudges, or kept silent to punish?
                Have I been honest with my spouse about money, or hidden income and debts?
                Have I allowed relatives or friends to come between us?
                Have I acted against the Church's teaching on openness to life in our married life?

                ## Our children
                Have I taught my children to pray and to know the faith, by word and by example?
                Have I made sure they were baptised, receive the sacraments, and attend Mass and catechism?
                Have I given them time, attention and correction with love, or only with anger?
                Have I favoured one child over another?
                Have I set a bad example by drinking, quarrelling, lying or bad language?

                ## The wider family and others
                Have I neglected my parents, my spouse's parents, or the elderly in my care?
                Have I cheated anyone, delayed paying wages or debts, or given or taken bribes?
                Have I gossiped about others, or damaged someone's good name?
                Have I been generous to the poor and to the needs of the Church?

                ## After
                _Confess your sins simply and honestly. Pray for your spouse and your children, and ask God for the grace to begin again._
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // PRAYERS TO OUR LADY

    protected function marian(): array
    {
        return [
            [
                'slug' => 'the-angelus',
                'title' => 'The Angelus',
                'summary' => 'Prayed at 6 am, noon and 6 pm. Replaced by the Regina Caeli in Eastertide.',
                'content' => <<<'TXT'
                **V.** The Angel of the Lord declared unto Mary.
                **R.** And she conceived of the Holy Spirit.
                _Hail Mary…_

                **V.** Behold the handmaid of the Lord.
                **R.** Be it done unto me according to thy word.
                _Hail Mary…_

                **V.** And the Word was made flesh.
                **R.** And dwelt among us.
                _Hail Mary…_

                **V.** Pray for us, O holy Mother of God.
                **R.** That we may be made worthy of the promises of Christ.

                Let us pray.
                Pour forth, we beseech thee, O Lord, thy grace into our hearts;
                that we, to whom the Incarnation of Christ thy Son
                was made known by the message of an angel,
                may by his Passion and Cross
                be brought to the glory of his Resurrection.
                Through the same Christ our Lord. Amen.
                TXT,
            ],
            [
                'slug' => 'regina-caeli',
                'title' => 'Regina Caeli',
                'summary' => 'In place of the Angelus from Easter Sunday to Pentecost.',
                'content' => <<<'TXT'
                **V.** Queen of heaven, rejoice, alleluia.
                **R.** For he whom you did merit to bear, alleluia,
                **V.** Has risen, as he said, alleluia.
                **R.** Pray for us to God, alleluia.

                **V.** Rejoice and be glad, O Virgin Mary, alleluia.
                **R.** For the Lord has truly risen, alleluia.

                Let us pray.
                O God, who gave joy to the world
                through the resurrection of thy Son, our Lord Jesus Christ,
                grant, we beseech thee, that through the intercession of the Virgin Mary, his Mother,
                we may obtain the joys of everlasting life.
                Through the same Christ our Lord. Amen.
                TXT,
            ],
            [
                'slug' => 'hail-holy-queen',
                'title' => 'Hail, Holy Queen',
                'summary' => 'The Salve Regina, said at the end of the Rosary.',
                'content' => <<<'TXT'
                Hail, holy Queen, Mother of mercy,
                our life, our sweetness and our hope.
                To thee do we cry, poor banished children of Eve;
                to thee do we send up our sighs,
                mourning and weeping in this valley of tears.
                Turn then, most gracious advocate,
                thine eyes of mercy toward us;
                and after this our exile,
                show unto us the blessed fruit of thy womb, Jesus.
                O clement, O loving, O sweet Virgin Mary.

                **V.** Pray for us, O holy Mother of God.
                **R.** That we may be made worthy of the promises of Christ.
                TXT,
            ],
            [
                'slug' => 'memorare',
                'title' => 'The Memorare',
                'summary' => 'Attributed to St Bernard of Clairvaux.',
                'content' => <<<'TXT'
                Remember, O most gracious Virgin Mary,
                that never was it known
                that anyone who fled to thy protection,
                implored thy help, or sought thy intercession,
                was left unaided.
                Inspired by this confidence,
                I fly unto thee, O Virgin of virgins, my Mother.
                To thee do I come, before thee I stand, sinful and sorrowful.
                O Mother of the Word Incarnate,
                despise not my petitions,
                but in thy mercy hear and answer me. Amen.
                TXT,
            ],
            [
                'slug' => 'sub-tuum-praesidium',
                'title' => 'We Fly to Thy Protection',
                'summary' => 'The Sub Tuum Praesidium, the oldest known prayer to Our Lady.',
                'content' => <<<'TXT'
                We fly to thy protection, O holy Mother of God.
                Despise not our petitions in our necessities,
                but deliver us always from all dangers,
                O glorious and blessed Virgin. Amen.
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // DEVOTIONS & LITANIES

    protected function devotion(): array
    {
        return [
            [
                'slug' => 'prayer-to-st-michael',
                'title' => 'Prayer to St Michael the Archangel',
                'summary' => 'Composed by Pope Leo XIII, and said after Mass in many parishes.',
                'content' => <<<'TXT'
                Saint Michael the Archangel,
                defend us in battle.
                Be our protection against the wickedness and snares of the devil.
                May God rebuke him, we humbly pray;
                and do thou, O Prince of the heavenly host,
                by the power of God,
                thrust into hell Satan and all the evil spirits
                who prowl about the world seeking the ruin of souls. Amen.
                TXT,
            ],
            [
                'slug' => 'divine-mercy-chaplet',
                'title' => 'Chaplet of the Divine Mercy',
                'summary' => 'Prayed on rosary beads, especially at three in the afternoon.',
                'content' => <<<'TXT'
                ## To begin
                Make the Sign of the Cross, then say one Our Father, one Hail Mary and the Apostles' Creed.

                ## On the large bead before each decade
                Eternal Father, I offer you the Body and Blood, Soul and Divinity
                of your dearly beloved Son, our Lord Jesus Christ,
                in atonement for our sins and those of the whole world.

                ## On the ten small beads of each decade
                For the sake of his sorrowful Passion,
                have mercy on us and on the whole world.

                ## To conclude, three times
                Holy God, Holy Mighty One, Holy Immortal One,
                have mercy on us and on the whole world.

                ## Closing
                O Blood and Water, which gushed forth from the Heart of Jesus
                as a fountain of mercy for us, I trust in you.
                Jesus, I trust in you.
                TXT,
            ],
            [
                'slug' => 'anima-christi',
                'title' => 'Anima Christi',
                'summary' => 'A prayer of thanksgiving after Holy Communion.',
                'content' => <<<'TXT'
                Soul of Christ, sanctify me.
                Body of Christ, save me.
                Blood of Christ, inebriate me.
                Water from the side of Christ, wash me.
                Passion of Christ, strengthen me.
                O good Jesus, hear me.
                Within thy wounds hide me.
                Suffer me not to be separated from thee.
                From the malicious enemy defend me.
                In the hour of my death call me,
                and bid me come unto thee,
                that with thy saints I may praise thee
                for ever and ever. Amen.
                TXT,
            ],
            [
                'slug' => 'prayer-of-st-francis',
                'title' => 'Prayer for Peace',
                'summary' => 'Known as the Prayer of St Francis.',
                'content' => <<<'TXT'
                Lord, make me an instrument of your peace.
                Where there is hatred, let me sow love;
                where there is injury, pardon;
                where there is doubt, faith;
                where there is despair, hope;
                where there is darkness, light;
                and where there is sadness, joy.

                O divine Master,
                grant that I may not so much seek
                to be consoled as to console;
                to be understood as to understand;
                to be loved as to love.
                For it is in giving that we receive;
                it is in pardoning that we are pardoned;
                and it is in dying that we are born to eternal life. Amen.
                TXT,
            ],
            [
                'slug' => 'litany-of-loreto',
                'title' => 'Litany of the Blessed Virgin Mary',
                'summary' => 'The Litany of Loreto. The responses are in bold.',
                'content' => <<<'TXT'
                Lord, have mercy. **Lord, have mercy.**
                Christ, have mercy. **Christ, have mercy.**
                Lord, have mercy. **Lord, have mercy.**
                Christ, hear us. **Christ, graciously hear us.**

                God the Father of heaven, **have mercy on us.**
                God the Son, Redeemer of the world, **have mercy on us.**
                God the Holy Spirit, **have mercy on us.**
                Holy Trinity, one God, **have mercy on us.**

                _To each of the following, answer:_ **pray for us.**

                Holy Mary,
                Holy Mother of God,
                Holy Virgin of virgins,
                Mother of Christ,
                Mother of the Church,
                Mother of Mercy,
                Mother of divine grace,
                Mother of Hope,
                Mother most pure,
                Mother most chaste,
                Mother inviolate,
                Mother undefiled,
                Mother most amiable,
                Mother most admirable,
                Mother of good counsel,
                Mother of our Creator,
                Mother of our Saviour,
                Virgin most prudent,
                Virgin most venerable,
                Virgin most renowned,
                Virgin most powerful,
                Virgin most merciful,
                Virgin most faithful,
                Mirror of justice,
                Seat of wisdom,
                Cause of our joy,
                Spiritual vessel,
                Vessel of honour,
                Singular vessel of devotion,
                Mystical rose,
                Tower of David,
                Tower of ivory,
                House of gold,
                Ark of the covenant,
                Gate of heaven,
                Morning star,
                Health of the sick,
                Refuge of sinners,
                Solace of migrants,
                Comfort of the afflicted,
                Help of Christians,
                Queen of Angels,
                Queen of Patriarchs,
                Queen of Prophets,
                Queen of Apostles,
                Queen of Martyrs,
                Queen of Confessors,
                Queen of Virgins,
                Queen of all Saints,
                Queen conceived without original sin,
                Queen assumed into heaven,
                Queen of the most holy Rosary,
                Queen of families,
                Queen of peace.

                Lamb of God, who takest away the sins of the world, **spare us, O Lord.**
                Lamb of God, who takest away the sins of the world, **graciously hear us, O Lord.**
                Lamb of God, who takest away the sins of the world, **have mercy on us.**

                **V.** Pray for us, O holy Mother of God.
                **R.** That we may be made worthy of the promises of Christ.

                Let us pray.
                Grant, we beseech thee, O Lord God,
                that we thy servants may enjoy perpetual health of mind and body;
                and by the glorious intercession of the Blessed Mary, ever Virgin,
                be delivered from present sorrow and obtain eternal joy.
                Through Christ our Lord. Amen.
                TXT,
            ],
        ];
    }
}
