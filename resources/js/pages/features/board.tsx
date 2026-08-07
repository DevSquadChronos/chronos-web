import { Head } from '@inertiajs/react';
import { useState, useRef } from 'react';
import { cn } from '@/lib/utils';

type Card = { id: number; title: string };
type Column = { id: number; title: string; cards: Card[] };

const INITIAL_BOARD: Column[] = [
    {
        id: 1,
        title: '1st Column',
        cards: [
            { id: 1, title: '1st Card' },
            { id: 2, title: '2nd Card' },
            { id: 3, title: '3rd Card' },
        ],
    },
    {
        id: 2,
        title: '2nd Column',
        cards: [
            { id: 5, title: '5th Card' },
            { id: 6, title: '6th Card' },
            { id: 7, title: '7th Card' },
        ],
    },
    {
        id: 3,
        title: '3rd Column',
        cards: [
            { id: 9, title: '9th Card' },
            { id: 10, title: '10th Card' },
            { id: 11, title: '11th Card' },
        ],
    },
];

let nextId = 20;

function moveCard(
    columns: Column[],
    card: Card,
    fromColId: number,
    toColId: number,
): Column[] {
    return columns.map((col) => {
        if (col.id === fromColId) {
            return {
                ...col,
                cards: col.cards.filter((c) => c.id !== card.id),
            };
        }

        if (col.id === toColId) {
            return { ...col, cards: [...col.cards, card] };
        }

        return col;
    });
}

export default function BoardPage() {
    const [board, setBoard] = useState<Column[]>(INITIAL_BOARD);
    const [newCardName, setNewCardName] = useState<Record<number, string>>({});
    const [newColName, setNewColName] = useState('');
    const [selectedCard, setSelectedCard] = useState<{
        card: Card;
        colTitle: string;
    } | null>(null);

    const dragCard = useRef<{ card: Card; fromColId: number } | null>(null);
    const dragOverCol = useRef<number | null>(null);

    function addCard(colId: number) {
        const name = newCardName[colId]?.trim();

        if (!name) {
            return;
        }

        setBoard((prev) =>
            prev.map((col) =>
                col.id === colId
                    ? {
                          ...col,
                          cards: [...col.cards, { id: nextId++, title: name }],
                      }
                    : col,
            ),
        );
        setNewCardName((p) => ({ ...p, [colId]: '' }));
    }

    function addColumn() {
        const name = newColName.trim();

        if (!name) {
            return;
        }

        setBoard((prev) => [...prev, { id: nextId++, title: name, cards: [] }]);
        setNewColName('');
    }

    function handleDragStart(card: Card, colId: number) {
        dragCard.current = { card, fromColId: colId };
    }

    function handleDrop(toColId: number) {
        if (!dragCard.current) {
            return;
        }

        const { card, fromColId } = dragCard.current;

        if (fromColId === toColId) {
            return;
        }

        setBoard((prev) => moveCard(prev, card, fromColId, toColId));

        dragCard.current = null;
    }

    return (
        <>
            <Head title="Board" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">Kanban Board</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Drag cards between columns. Click a card to inspect it.
                    </p>
                </div>

                <div className="flex gap-4 overflow-x-auto pb-4">
                    {board.map((col) => (
                        <div
                            key={col.id}
                            role="group"
                            aria-label={col.title}
                            className="bg-muted/50 flex min-w-56 flex-col rounded-lg border p-3"
                            onDragOver={(e) => {
                                e.preventDefault();
                                dragOverCol.current = col.id;
                            }}
                            onDrop={() => handleDrop(col.id)}
                        >
                            <h3 className="mb-3 font-semibold">{col.title}</h3>

                            <div className="flex flex-col gap-2">
                                {col.cards.map((card) => (
                                    <div
                                        key={card.id}
                                        role="button"
                                        tabIndex={0}
                                        draggable
                                        onDragStart={() =>
                                            handleDragStart(card, col.id)
                                        }
                                        onClick={() =>
                                            setSelectedCard({
                                                card,
                                                colTitle: col.title,
                                            })
                                        }
                                        onKeyDown={(e) => {
                                            if (
                                                e.key === 'Enter' ||
                                                e.key === ' '
                                            ) {
                                                e.preventDefault();
                                                setSelectedCard({
                                                    card,
                                                    colTitle: col.title,
                                                });
                                            }
                                        }}
                                        className={cn(
                                            'cursor-pointer rounded border bg-white px-3 py-2 text-sm shadow-xs transition-shadow hover:shadow-sm dark:bg-zinc-800',
                                        )}
                                    >
                                        {card.title}
                                    </div>
                                ))}
                            </div>

                            <input
                                className="mt-3 border-0 bg-transparent text-sm outline-none placeholder:text-gray-400"
                                placeholder="Add task…"
                                value={newCardName[col.id] ?? ''}
                                onChange={(e) =>
                                    setNewCardName((p) => ({
                                        ...p,
                                        [col.id]: e.target.value,
                                    }))
                                }
                                onKeyDown={(e) =>
                                    e.key === 'Enter' && addCard(col.id)
                                }
                            />
                        </div>
                    ))}

                    <div className="min-w-48 shrink-0">
                        <input
                            className="bg-muted/30 w-full rounded-lg border p-3 text-sm outline-none placeholder:text-gray-400"
                            placeholder="Add column…"
                            value={newColName}
                            onChange={(e) => setNewColName(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && addColumn()}
                        />
                    </div>
                </div>
            </div>

            {/* Card detail modal */}
            {selectedCard && (
                <div className="fixed inset-0 z-50 flex items-center justify-center">
                    <button
                        type="button"
                        aria-label="Close"
                        className="absolute inset-0 cursor-default border-0 bg-black/50 p-0"
                        onClick={() => setSelectedCard(null)}
                    />
                    <div className="bg-background relative min-w-72 rounded-lg border p-6 shadow-lg">
                        <h2 className="mb-4 text-lg font-semibold">
                            Task Info
                        </h2>
                        <dl className="space-y-2 text-sm">
                            <div className="flex justify-between gap-8">
                                <dt className="text-muted-foreground">Task</dt>
                                <dd className="font-medium">
                                    {selectedCard.card.title}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-8">
                                <dt className="text-muted-foreground">
                                    Column
                                </dt>
                                <dd className="font-medium">
                                    {selectedCard.colTitle}
                                </dd>
                            </div>
                        </dl>
                        <button
                            className="mt-4 text-sm underline"
                            onClick={() => setSelectedCard(null)}
                        >
                            Close
                        </button>
                    </div>
                </div>
            )}
        </>
    );
}
