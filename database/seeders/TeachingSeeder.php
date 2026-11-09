<?php

namespace Database\Seeders;

use App\Enums\StatusDefault;
use App\Enums\TeachingCategoryEnum;
use App\Models\Teaching;

/**
 * A starter "Learn the faith": a little catechism in questions and answers,
 * the seven sacraments explained, the heart of Church teaching, an outline of
 * Church history, Our Lady and the saints, and the seasons of the year.
 *
 * Unpublished, always - like the sacrament drafts. This is teaching that goes
 * out in the parish's name, so the parish priest or the catechist reads each
 * lesson, adjusts it to how the parish teaches, and publishes it. A lesson
 * that already exists is found by its fixed slug and never overwritten.
 *
 * Written in RichTextSeeder's plain format. The answers follow the Catechism
 * of the Catholic Church, in plain words of the parish's own.
 */
class TeachingSeeder extends RichTextSeeder
{
    public function run(): void
    {
        foreach ($this->book() as $categoryValue => $lessons) {
            foreach (array_values($lessons) as $index => $lesson) {
                $row = Teaching::query()->firstOrNew(['slug' => $lesson['slug']]);

                if ($row->exists) {
                    continue;
                }

                $row->fill([
                    'teaching_category' => TeachingCategoryEnum::from($categoryValue),
                    'title' => $lesson['title'],
                    'summary' => $lesson['summary'] ?? null,
                    'content' => $this->html($lesson['content']),
                    'flow_order' => ($index + 1) * 10,
                    'status' => StatusDefault::ACTIVE,
                ]);
                $row->save();
            }
        }
    }

    /**
     * @return array<string, array<int, array{slug: string, title: string, summary?: string, content: string}>>
     */
    protected function book(): array
    {
        return [
            TeachingCategoryEnum::CATECHISM->value => $this->catechism(),
            TeachingCategoryEnum::SACRAMENTS->value => $this->sacraments(),
            TeachingCategoryEnum::DOCTRINE->value => $this->doctrine(),
            TeachingCategoryEnum::HISTORY->value => $this->history(),
            TeachingCategoryEnum::SAINTS->value => $this->saints(),
            TeachingCategoryEnum::SEASONS->value => $this->seasons(),
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // CATECHISM

    protected function catechism(): array
    {
        return [
            [
                'slug' => 'catechism-god-and-creation',
                'title' => 'Lesson 1: God and creation',
                'summary' => 'Who made us, and why.',
                'content' => <<<'TXT'
                **Q. Who made us?**
                God made us.

                **Q. Who is God?**
                God is the one, eternal Creator of heaven and earth and of all things, seen and unseen. He is infinitely good, all-knowing and all-powerful.

                **Q. Why did God make us?**
                God made us to know him, to love him and to serve him in this world, and to be happy with him for ever in the next.

                **Q. Where is God?**
                God is everywhere. He sees us and watches over us always.

                **Q. Did God make us like the animals?**
                No. God made us in his own image and likeness, with a body and a soul that will never die, able to know and love him.

                _Catechism of the Catholic Church, 279–301, 355–368._
                TXT,
            ],
            [
                'slug' => 'catechism-the-holy-trinity',
                'title' => 'Lesson 2: The Holy Trinity',
                'summary' => 'One God in three divine Persons.',
                'content' => <<<'TXT'
                **Q. Is there more than one God?**
                No. There is only one God.

                **Q. How many Persons are there in God?**
                In the one God there are three divine Persons: the Father, the Son and the Holy Spirit.

                **Q. Are they three gods?**
                No. The Father is God, the Son is God and the Holy Spirit is God, yet they are not three gods but one God. This is the mystery of the Holy Trinity.

                **Q. How do we know about the Trinity?**
                Jesus revealed it to us. He sent the Apostles to baptise "in the name of the Father and of the Son and of the Holy Spirit" (Matthew 28:19).

                _Catechism of the Catholic Church, 232–267._
                TXT,
            ],
            [
                'slug' => 'catechism-sin-and-the-fall',
                'title' => 'Lesson 3: Sin and the Fall',
                'summary' => 'Original sin, and the sins we commit.',
                'content' => <<<'TXT'
                **Q. Were our first parents created good?**
                Yes. God created Adam and Eve good and happy, in friendship with him.

                **Q. What happened to them?**
                They disobeyed God, and lost that friendship for themselves and for all their children. This first sin, passed on to every human being, is called original sin.

                **Q. What is sin?**
                Sin is any thought, word, deed or omission against the law of God.

                **Q. What is mortal sin?**
                A grave offence against God, committed with full knowledge and deliberate consent. It cuts us off from God's life of grace.

                **Q. What is venial sin?**
                A lesser offence, which weakens but does not destroy our friendship with God.

                _Catechism of the Catholic Church, 385–412, 1849–1864._
                TXT,
            ],
            [
                'slug' => 'catechism-jesus-christ',
                'title' => 'Lesson 4: Jesus Christ, our Saviour',
                'summary' => 'The Son of God made man.',
                'content' => <<<'TXT'
                **Q. Did God leave us in sin?**
                No. God promised a Saviour, and sent his only Son.

                **Q. Who is Jesus Christ?**
                Jesus Christ is the Son of God, the Second Person of the Holy Trinity, who became man for us.

                **Q. How did the Son of God become man?**
                By the power of the Holy Spirit he was conceived in the womb of the Virgin Mary and born at Bethlehem. This is the Incarnation.

                **Q. Is Jesus God or man?**
                Jesus is both: true God and true man, one divine Person with two natures.

                **Q. What did Jesus do to save us?**
                He suffered and died on the Cross to make up for our sins, and rose from the dead on the third day. By his death and resurrection he opened for us the gates of heaven.

                _Catechism of the Catholic Church, 422–682._
                TXT,
            ],
            [
                'slug' => 'catechism-holy-spirit-and-the-church',
                'title' => 'Lesson 5: The Holy Spirit and the Church',
                'summary' => 'The Spirit who gives life, and the Church Christ founded.',
                'content' => <<<'TXT'
                **Q. Who is the Holy Spirit?**
                The Holy Spirit is the Third Person of the Holy Trinity, the Lord and giver of life, sent by the Father and the Son.

                **Q. When did the Holy Spirit come upon the Church?**
                On the day of Pentecost, fifty days after Easter, when he came down upon Mary and the Apostles.

                **Q. What is the Church?**
                The Church is the family of God's people, the Body of Christ, founded by Jesus on the Apostles with St Peter as their head.

                **Q. What are the four marks of the Church?**
                The Church is one, holy, catholic and apostolic.

                **Q. Who leads the Church today?**
                The Pope, the successor of St Peter, and the bishops in communion with him, who are the successors of the Apostles.

                _Catechism of the Catholic Church, 683–962._
                TXT,
            ],
            [
                'slug' => 'catechism-grace-and-the-sacraments',
                'title' => 'Lesson 6: Grace and the sacraments',
                'summary' => 'How God shares his life with us.',
                'content' => <<<'TXT'
                **Q. What is grace?**
                Grace is a free gift of God, a share in his own life, which makes us holy and helps us to do good.

                **Q. How do we receive grace?**
                Chiefly through prayer and the sacraments.

                **Q. What is a sacrament?**
                A sacrament is an outward sign, instituted by Christ and entrusted to the Church, through which God gives us his grace.

                **Q. How many sacraments are there?**
                Seven: Baptism, Confirmation, the Holy Eucharist, Penance, the Anointing of the Sick, Holy Orders and Matrimony.

                _Catechism of the Catholic Church, 1113–1134, 1996–2005._
                TXT,
            ],
            [
                'slug' => 'catechism-prayer',
                'title' => 'Lesson 7: Prayer',
                'summary' => 'Lifting the mind and heart to God.',
                'content' => <<<'TXT'
                **Q. What is prayer?**
                Prayer is the raising of the mind and heart to God, to adore him, thank him, ask his pardon and ask for what we need.

                **Q. Which is the best prayer?**
                The Our Father, because Jesus himself taught it to us. The greatest prayer of the Church is the Holy Mass.

                **Q. When should we pray?**
                Every day: in the morning and at night, before and after meals, and whenever we are tempted or in need.

                **Q. Should we pray to Mary and the saints?**
                We ask them to pray for us, as we ask our friends to pray for us. We worship God alone.

                _Catechism of the Catholic Church, 2558–2565, 2759–2865._
                TXT,
            ],
            [
                'slug' => 'catechism-the-last-things',
                'title' => 'Lesson 8: The last things',
                'summary' => 'Death, judgement, heaven and hell.',
                'content' => <<<'TXT'
                **Q. What happens when we die?**
                The soul is separated from the body and is judged by God at once.

                **Q. What is heaven?**
                Heaven is everlasting happiness with God, Mary and all the saints.

                **Q. What is purgatory?**
                Purgatory is the final cleansing of those who die in God's friendship but are not yet wholly purified. We help them by our prayers and by offering Mass for them.

                **Q. What is hell?**
                Hell is everlasting separation from God, chosen by those who die in mortal sin without repentance.

                **Q. What will happen at the end of the world?**
                Christ will come again in glory to judge the living and the dead, and our bodies will rise again.

                _Catechism of the Catholic Church, 988–1060._
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE SACRAMENTS EXPLAINED

    protected function sacraments(): array
    {
        return [
            [
                'slug' => 'sacrament-baptism-explained',
                'title' => 'Baptism',
                'summary' => 'Born again of water and the Spirit.',
                'content' => <<<'TXT'
                Baptism is the first of the sacraments and the door to all the others. Through it we are freed from original sin and all personal sin, born again as children of God, and made members of the Church.

                ## The sign
                Water is poured on the head, or the person is immersed, while the minister says: "N., I baptise you in the name of the Father, and of the Son, and of the Holy Spirit."

                ## Why it matters
                Jesus said, "No one can enter the kingdom of God without being born of water and the Spirit" (John 3:5). Baptism marks the soul for ever as belonging to Christ, so it is received only once.

                _Catechism of the Catholic Church, 1213–1284._
                TXT,
            ],
            [
                'slug' => 'sacrament-confirmation-explained',
                'title' => 'Confirmation',
                'summary' => 'Sealed with the gift of the Holy Spirit.',
                'content' => <<<'TXT'
                Confirmation completes the grace of Baptism. The Holy Spirit is given in fullness, as at Pentecost, to make us strong witnesses to Christ.

                ## The sign
                The bishop lays hands on the candidate and anoints the forehead with chrism, saying: "Be sealed with the Gift of the Holy Spirit."

                ## The gifts of the Holy Spirit
                Wisdom, understanding, counsel, fortitude, knowledge, piety and fear of the Lord.

                _Catechism of the Catholic Church, 1285–1321._
                TXT,
            ],
            [
                'slug' => 'sacrament-eucharist-explained',
                'title' => 'The Holy Eucharist',
                'summary' => 'The Body and Blood of Christ, the source and summit of the Christian life.',
                'content' => <<<'TXT'
                In the Eucharist, Jesus Christ is truly present - Body, Blood, soul and divinity - under the appearances of bread and wine. At the consecration the bread and wine become his Body and Blood. The Church calls this change transubstantiation.

                ## The Mass
                The Mass makes present the one sacrifice of Christ on the Cross. It is the greatest prayer of the Church, and every Catholic is bound to take part in it on Sundays and holy days of obligation.

                ## Receiving Holy Communion
                To receive worthily we must be in a state of grace, having confessed any mortal sin, and keep the Eucharistic fast of one hour from food and drink (water and medicine excepted).

                _Catechism of the Catholic Church, 1322–1419._
                TXT,
            ],
            [
                'slug' => 'sacrament-penance-explained',
                'title' => 'Penance and Reconciliation',
                'summary' => 'God\'s forgiveness for sins committed after Baptism.',
                'content' => <<<'TXT'
                In the Sacrament of Penance, also called Confession or Reconciliation, Christ forgives through the priest the sins we have committed after Baptism, and reconciles us with God and with the Church.

                ## What the penitent does
                Examines his or her conscience, is sorry for sin, confesses it to the priest, and does the penance given.

                ## The seal of confession
                A priest may never reveal what he hears in confession, for any reason at all.

                Catholics are bound to confess grave sins at least once a year. Frequent confession, even of venial sins, is a great help in growing in holiness.

                _Catechism of the Catholic Church, 1422–1498._
                TXT,
            ],
            [
                'slug' => 'sacrament-anointing-explained',
                'title' => 'Anointing of the Sick',
                'summary' => 'Strength and healing for the seriously ill and the elderly.',
                'content' => <<<'TXT'
                The Anointing of the Sick gives strength, peace and courage to those who are seriously ill or weakened by age. It unites their suffering to Christ's, forgives sins, and sometimes restores bodily health if that is God's will.

                ## The sign
                The priest anoints the forehead and hands with the oil of the sick.

                Do not wait until the last moment. Call the parish as soon as someone is seriously ill, or before major surgery. It may be received more than once.

                _Catechism of the Catholic Church, 1499–1532._
                TXT,
            ],
            [
                'slug' => 'sacrament-holy-orders-explained',
                'title' => 'Holy Orders',
                'summary' => 'Bishops, priests and deacons, ordained to serve.',
                'content' => <<<'TXT'
                Through Holy Orders the mission Christ gave to his Apostles continues in the Church. It has three degrees: bishop, priest and deacon.

                ## The sign
                The bishop lays hands on the one being ordained and says the prayer of consecration.

                Pray for vocations to the priesthood and religious life, especially from our own parish families.

                _Catechism of the Catholic Church, 1536–1600._
                TXT,
            ],
            [
                'slug' => 'sacrament-matrimony-explained',
                'title' => 'Matrimony',
                'summary' => 'The lifelong covenant of a man and a woman.',
                'content' => <<<'TXT'
                In Matrimony a baptised man and woman give themselves to each other in a lifelong, faithful covenant, open to children. Christ raised marriage to a sacrament, so the couple's love becomes a sign of his love for the Church.

                ## The ministers
                The bride and groom themselves are the ministers of the sacrament, giving their consent before the priest or deacon and two witnesses.

                ## The marks of marriage
                Unity, faithfulness, permanence and openness to life.

                _Catechism of the Catholic Church, 1601–1666._
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // CHURCH TEACHING

    protected function doctrine(): array
    {
        return [
            [
                'slug' => 'teaching-the-ten-commandments',
                'title' => 'The Ten Commandments',
                'summary' => 'God\'s law, given to Moses and fulfilled in Christ.',
                'content' => <<<'TXT'
                1. I am the Lord your God: you shall not have strange gods before me.
                2. You shall not take the name of the Lord your God in vain.
                3. Remember to keep holy the Lord's Day.
                4. Honour your father and your mother.
                5. You shall not kill.
                6. You shall not commit adultery.
                7. You shall not steal.
                8. You shall not bear false witness against your neighbour.
                9. You shall not covet your neighbour's wife.
                10. You shall not covet your neighbour's goods.

                ## The great commandment
                Jesus summed them up: "You shall love the Lord your God with all your heart, with all your soul and with all your mind… and you shall love your neighbour as yourself" (Matthew 22:37–39).

                _Catechism of the Catholic Church, 2052–2557._
                TXT,
            ],
            [
                'slug' => 'teaching-precepts-of-the-church',
                'title' => 'The Precepts of the Church',
                'summary' => 'The least every Catholic is asked to do.',
                'content' => <<<'TXT'
                1. Attend Mass on Sundays and holy days of obligation, and rest from unnecessary work.
                2. Confess your sins at least once a year.
                3. Receive Holy Communion at least during the Easter season.
                4. Keep the days of fasting and abstinence the Church sets.
                5. Help to provide for the needs of the Church.

                _Catechism of the Catholic Church, 2041–2043._
                TXT,
            ],
            [
                'slug' => 'teaching-the-beatitudes',
                'title' => 'The Beatitudes',
                'summary' => 'The way of happiness Jesus taught on the mountain.',
                'content' => <<<'TXT'
                Blessed are the poor in spirit, for theirs is the kingdom of heaven.
                Blessed are those who mourn, for they shall be comforted.
                Blessed are the meek, for they shall inherit the earth.
                Blessed are those who hunger and thirst for righteousness, for they shall be satisfied.
                Blessed are the merciful, for they shall obtain mercy.
                Blessed are the pure in heart, for they shall see God.
                Blessed are the peacemakers, for they shall be called sons of God.
                Blessed are those who are persecuted for righteousness' sake, for theirs is the kingdom of heaven.

                _Matthew 5:3–10. Catechism of the Catholic Church, 1716–1729._
                TXT,
            ],
            [
                'slug' => 'teaching-works-of-mercy',
                'title' => 'The Works of Mercy',
                'summary' => 'Love of neighbour, made practical.',
                'content' => <<<'TXT'
                ## The corporal works of mercy
                Feed the hungry. Give drink to the thirsty. Clothe the naked. Shelter the homeless. Visit the sick. Visit the imprisoned. Bury the dead.

                ## The spiritual works of mercy
                Instruct the ignorant. Counsel the doubtful. Admonish sinners. Bear wrongs patiently. Forgive offences willingly. Comfort the afflicted. Pray for the living and the dead.

                _Catechism of the Catholic Church, 2447._
                TXT,
            ],
            [
                'slug' => 'teaching-catholic-social-teaching',
                'title' => 'Catholic Social Teaching',
                'summary' => 'The Gospel applied to life in society.',
                'content' => <<<'TXT'
                The Church's social teaching applies the Gospel to work, politics, the economy and the care of creation. Its main principles:

                ## The dignity of the human person
                Every human life is sacred, from conception to natural death.

                ## The common good
                Society must be ordered so that every person and family can flourish.

                ## Solidarity
                We are one human family, responsible for one another.

                ## Subsidiarity
                Decisions are best taken as close as possible to the people they affect.

                ## The preferential option for the poor
                The needs of the poor and vulnerable come first.

                ## The dignity of work
                Work is for the person, not the person for work; workers are owed a just wage.

                ## Care for creation
                The earth is God's gift, held in trust for those who come after us.
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // CHURCH HISTORY

    protected function history(): array
    {
        return [
            [
                'slug' => 'history-the-apostolic-church',
                'title' => 'The Church of the Apostles',
                'summary' => 'From Pentecost to the first martyrs.',
                'content' => <<<'TXT'
                The Church was born at Pentecost, when the Holy Spirit came upon the Apostles in Jerusalem. Led by St Peter, they preached that Jesus had risen, and thousands were baptised.

                The Gospel spread quickly through the Roman Empire, carried above all by St Paul on his missionary journeys. Christians met to "break bread" on the Lord's Day, as we do at Mass.

                Persecution came early. St Stephen was the first martyr, and tradition holds that St Peter and St Paul were martyred in Rome under the Emperor Nero. For nearly three centuries Christians were persecuted from time to time, until the Emperor Constantine granted them freedom of worship in AD 313.
                TXT,
            ],
            [
                'slug' => 'history-the-councils',
                'title' => 'The great Councils',
                'summary' => 'How the Church has gathered to guard the faith.',
                'content' => <<<'TXT'
                When the faith has been questioned, the bishops have gathered with the Pope in ecumenical councils to state it clearly.

                ## Nicaea (325)
                Taught that the Son is God, "consubstantial with the Father", against Arius. The Nicene Creed we say at Mass grew from this council.

                ## Constantinople (381)
                Taught the divinity of the Holy Spirit and completed the Creed.

                ## Ephesus (431)
                Proclaimed Mary the Mother of God (Theotokos).

                ## Chalcedon (451)
                Taught that Christ is one Person in two natures, truly God and truly man.

                ## Trent (1545–1563)
                Answered the Protestant Reformation and renewed the Church's teaching on the sacraments and Scripture.

                ## Vatican I (1869–1870)
                Defined the primacy and infallibility of the Pope.

                ## Vatican II (1962–1965)
                Renewed the liturgy, allowed Mass in the language of the people, and called all the baptised to holiness and mission.
                TXT,
            ],
            [
                'slug' => 'history-the-church-in-nigeria',
                'title' => 'The Church in Nigeria',
                'summary' => 'From the first missionaries to a Church that now sends missionaries.',
                'content' => <<<'TXT'
                Portuguese missionaries first brought the faith to the kingdoms of Benin and Warri in the fifteenth and sixteenth centuries, but those early missions did not last.

                The modern mission began in the 1860s. Priests of the Society of African Missions (SMA) arrived in Lagos in 1868 and worked westward and inland. In 1885 the Holy Ghost Fathers (Spiritans) arrived at Onitsha, and from there the faith spread across the east of the country through schools, hospitals and catechists.

                Blessed Cyprian Michael Iwene Tansi, a Nigerian priest and later a Cistercian monk, was beatified by Pope St John Paul II at Oba, near Onitsha, in 1998 - the first Nigerian to be declared Blessed.

                Today the Church in Nigeria is one of the largest and most vibrant in the world, with full seminaries, many religious vocations, and Nigerian priests and sisters serving as missionaries on every continent.

                _The parish may add its own diocese's story here._
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // OUR LADY & THE SAINTS

    protected function saints(): array
    {
        return [
            [
                'slug' => 'saints-the-blessed-virgin-mary',
                'title' => 'The Blessed Virgin Mary',
                'summary' => 'The Mother of God and our Mother.',
                'content' => <<<'TXT'
                Mary is the Mother of Jesus, and so the Mother of God. From the Cross Jesus gave her to us as our Mother (John 19:26–27). We honour her above all the saints, but we worship God alone.

                ## The four Marian dogmas
                **Mother of God:** proclaimed at the Council of Ephesus in 431.
                **Perpetual Virginity:** Mary remained a virgin before, during and after the birth of Jesus.
                **The Immaculate Conception:** from the first moment of her life Mary was kept free from original sin (defined in 1854).
                **The Assumption:** at the end of her earthly life Mary was taken up body and soul into heaven (defined in 1950).

                _Catechism of the Catholic Church, 484–511, 963–975._
                TXT,
            ],
            [
                'slug' => 'saints-what-is-a-saint',
                'title' => 'What is a saint?',
                'summary' => 'The communion of saints, and how the Church names a saint.',
                'content' => <<<'TXT'
                A saint is anyone who is in heaven with God. The Church "canonises" some of them - declares for certain that they are in heaven - so that we can learn from their lives and ask their prayers.

                ## The steps
                **Servant of God:** the cause is opened.
                **Venerable:** the person is found to have lived the virtues heroically.
                **Blessed:** after a miracle through their intercession is approved (or for a martyr, after martyrdom is confirmed).
                **Saint:** after a further approved miracle.

                ## The communion of saints
                The Church on earth, the souls in purgatory and the saints in heaven are one family in Christ, and we pray for one another.
                TXT,
            ],
            [
                'slug' => 'saints-blessed-iwene-tansi',
                'title' => 'Blessed Cyprian Michael Iwene Tansi',
                'summary' => 'Nigerian priest and monk.',
                'content' => <<<'TXT'
                Iwene Tansi was born near Aguleri in present-day Anambra State and baptised Michael. He was ordained a priest in 1937 and served the parishes of the east with great zeal, known for his prayer, his simple life and his care for families and for the young.

                In 1950 he entered the Cistercian abbey of Mount Saint Bernard in England, taking the name Cyprian, hoping to bring monastic life back to Africa. He died there in 1964.

                Pope St John Paul II beatified him at Oba, Nigeria, on 22 March 1998. His feast is kept on 20 January.

                Blessed Cyprian Michael Iwene Tansi, pray for us.
                TXT,
            ],
        ];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE LITURGICAL YEAR

    protected function seasons(): array
    {
        return [
            [
                'slug' => 'seasons-the-liturgical-year',
                'title' => 'The liturgical year',
                'summary' => 'How the Church lives the life of Christ through the year.',
                'content' => <<<'TXT'
                Each year the Church walks through the whole mystery of Christ, from the waiting for his coming to his return in glory.

                ## Advent
                Four weeks of joyful waiting for Christmas. Colour: violet (rose on the third Sunday).

                ## Christmas
                From the Nativity to the Baptism of the Lord. Colour: white.

                ## Lent
                Forty days of prayer, fasting and almsgiving, from Ash Wednesday to Holy Thursday. Colour: violet.

                ## The Paschal Triduum
                Holy Thursday evening to Easter Sunday evening - the heart of the whole year.

                ## Easter
                Fifty days of rejoicing, from Easter Sunday to Pentecost. Colour: white.

                ## Ordinary Time
                The weeks between, when we follow the public life of Jesus. Colour: green.

                Red is worn on Palm Sunday, Good Friday, Pentecost and the feasts of martyrs.
                TXT,
            ],
            [
                'slug' => 'seasons-lent-fasting-and-abstinence',
                'title' => 'Lent, fasting and abstinence',
                'summary' => 'What the Church asks of us in Lent.',
                'content' => <<<'TXT'
                Lent prepares us to celebrate Easter with renewed hearts, through prayer, fasting and almsgiving.

                ## Fasting
                On Ash Wednesday and Good Friday, Catholics from 18 to 59 years of age take only one full meal, with two smaller ones that together do not equal it.

                ## Abstinence
                On Ash Wednesday, Good Friday and the Fridays of Lent, Catholics from 14 years of age abstain from meat.

                The sick, pregnant and nursing mothers, and others with good reason are excused. Follow the directions of the Bishops' Conference and the parish for this year.
                TXT,
            ],
            [
                'slug' => 'seasons-holy-week',
                'title' => 'Holy Week',
                'summary' => 'From Palm Sunday to the Easter Vigil.',
                'content' => <<<'TXT'
                ## Palm Sunday
                We carry palms in procession, welcoming Christ as King, and hear the Passion read.

                ## Holy Thursday
                The Mass of the Lord's Supper remembers the institution of the Eucharist and the priesthood, and the washing of feet. Afterwards we watch with the Lord at the altar of repose.

                ## Good Friday
                The one day with no Mass. We hear the Passion, venerate the Cross and receive Holy Communion. It is a day of fasting and abstinence.

                ## Holy Saturday and the Easter Vigil
                After a day of silence at the tomb, the Vigil begins in darkness with the new fire and the Easter candle. Catechumens are baptised, and the Church sings the Alleluia again: Christ is risen!
                TXT,
            ],
        ];
    }
}
