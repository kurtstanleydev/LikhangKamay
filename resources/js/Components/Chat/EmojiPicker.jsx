import React, { useMemo, useState } from 'react';
const GROUPS = [
    { label: 'Smileys', items: ['😀','😁','😂','🤣','😊','😍','🥰','😘','🤩','😎','🥳','🙌','👏','👍','👎','🙏','🤝','💪','🫶','❤️','🧡','💛','💚','💙','✨','🔥','💯','🎉','🎊','✅'] },
    { label: 'Crafts & Shop', items: ['🏺','🪵','🧵','🧶','🧺','🎨','🖌️','🕯️','🪴','🌿','🎁','📦','🛍️','🏷️','💳','💵','🧾','🚚','📍','🕒','⭐','🌟','💬','📸','📎','🏠','🛠️','🔨','✂️','📐'] },
    { label: 'Reactions', items: ['😅','😇','😉','😌','🤔','😮','😢','😭','😤','🤯','🥺','🤗','🤭','🤫','🫡','👌','✌️','🤞','👋','💐','🌸','🌻','☕','🍵','🇵🇭','🔔','⚡','💡','📌','🫶'] },
];
export default function EmojiPicker({ onEmojiClick }) {
    const [tab, setTab] = useState(0);
    const [q, setQ] = useState('');
    const emojis = useMemo(() => {
        if (!q.trim()) return GROUPS[tab].items;
        const term = q.trim().toLowerCase();
        const matched = GROUPS.filter((g) => g.label.toLowerCase().includes(term)).flatMap((g) => g.items);
        return matched.length ? matched : GROUPS.flatMap((g) => g.items);
    }, [tab, q]);
    return (
        <div className="w-[280px] bg-white p-2.5 text-stone-800 select-none">
            <input type="text" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Filter category..." className="mb-2 w-full rounded-lg border border-stone-200 bg-stone-50 px-2.5 py-1.5 text-xs focus:border-clay-400 focus:outline-none" />
            {!q.trim() && (
                <div className="mb-2 flex gap-1 border-b border-stone-100 pb-1.5">
                    {GROUPS.map((g, i) => (
                        <button key={g.label} type="button" onClick={() => setTab(i)} className={`flex-1 rounded-md px-1.5 py-1 text-[11px] font-semibold transition-colors ${tab === i ? 'bg-clay-100 text-clay-700' : 'text-stone-500 hover:bg-stone-100'}`}>
                            {g.label}
                        </button>
                    ))}
                </div>
            )}
            <div className="grid max-h-[200px] grid-cols-6 gap-1 overflow-y-auto">
                {emojis.map((emoji, idx) => (
                    <button key={`${emoji}-${idx}`} type="button" onClick={() => onEmojiClick({ emoji })} className="flex h-9 w-9 items-center justify-center rounded-lg text-lg transition-transform hover:scale-110 hover:bg-stone-100 active:scale-95">
                        {emoji}
                    </button>
                ))}
            </div>
        </div>
    );
}