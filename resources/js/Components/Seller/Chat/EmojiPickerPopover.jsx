import React from 'react';
import EmojiPicker from '@/Components/Chat/EmojiPicker';
export default function EmojiPickerPopover({ showEmojiPicker, emojiPickerRef, onEmojiClick }) {
    if (!showEmojiPicker) return null;
    return (<div ref={emojiPickerRef} className="absolute bottom-full right-3 z-50 mb-2 overflow-hidden rounded-2xl border border-stone-200 shadow-xl sm:right-4"><EmojiPicker onEmojiClick={onEmojiClick} /></div>);
}