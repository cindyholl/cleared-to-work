export type SymbolLessonPayload = {
    intro: string;
    cards: Array<{
        src: string;
        title: string;
        text: string;
        alt: string;
    }>;
    note: string;
    next: string;
};

export default function SymbolLesson({ lesson }: { lesson: SymbolLessonPayload }) {
    return (
        <div className="symbol-lesson">
            <p className="symbol-intro">{lesson.intro}</p>
            <div className="symbol-grid">
                {lesson.cards.map((card) => (
                    <article key={card.src} className="symbol-card">
                        <img src={card.src} alt={card.alt} width={88} height={88} />
                        <div>
                            <h2>{card.title}</h2>
                            <p>{card.text}</p>
                        </div>
                    </article>
                ))}
            </div>
            <p className="symbol-note">{lesson.note}</p>
            <p className="symbol-next">{lesson.next}</p>
        </div>
    );
}
