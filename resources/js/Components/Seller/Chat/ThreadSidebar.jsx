import React, { useState, useEffect, useRef } from 'react';
import { X, FileIcon, Smile } from 'lucide-react';
import UserAvatar from '@/Components/UserAvatar';
import { motion } from '@/lib/motion';
import ThreadReplyInput from './ThreadReplyInput';
export default function ThreadSidebar({ auth, parent, replies = [], onClose, loading = false, error = null, onRetry = null, onReplySuccess, onToggleReaction, eligibleContacts = [] }) {
    const repliesEndRef = useRef(null);
    const [activePickerId, setActivePickerId] = useState(null);
    const [isDesktop, setIsDesktop] = useState(false);
    useEffect(() => {
        const checkResponsive = () => { setIsDesktop(window.innerWidth >= 1280); };
        checkResponsive();
        window.addEventListener('resize', checkResponsive);
        return () => window.removeEventListener('resize', checkResponsive);
    }, []);
    useEffect(() => {
        repliesEndRef.current?.scrollIntoView({ behavior: 'instant' });
    }, [replies]);
    if (!parent) return null;
    const sidebarVariants = {
        initial: isDesktop ? { x: '100%', width: 0, opacity: 0 } : { x: '100%', opacity: 1 },
        animate: { x: 0, width: isDesktop ? 320 : 'auto', opacity: 1 },
        exit: isDesktop ? { x: '100%', width: 0, opacity: 0 } : { x: '100%', opacity: 0 }
    };
    return (
        <>
            <motion.div initial={{ opacity: 0 }} className="fixed inset-0 bg-stone-900/35 backdrop-blur-[1px] z-50 xl:hidden" onClick={onClose} />
            <motion.div variants={sidebarVariants} initial="initial" animate="animate" exit="exit" className="fixed inset-y-0 right-0 z-50 xl:z-auto w-80 max-w-[85vw] xl:max-w-none bg-white border-l border-stone-200 flex flex-col shrink-0 h-full shadow-2xl xl:shadow-none xl:relative font-sans text-stone-850 overflow-hidden">
                <header className="px-5 py-4 border-b border-stone-100 flex items-center justify-between shrink-0">
                    <h3 className="font-bold text-stone-900 text-sm tracking-wide uppercase">Thread</h3>
                    <button onClick={onClose} className="p-2 -mr-2 text-stone-400 hover:text-stone-600 rounded-full transition-colors min-h-[44px] min-w-[44px] flex items-center justify-center" type="button"><X size={18} /></button>
                </header>
                <div className="p-4 bg-stone-50 border-b border-stone-100 shrink-0 group relative">
                    <div className="flex items-start gap-2.5">
                        <UserAvatar user={{ name: parent.sender_name, avatar: parent.sender_avatar }} className="w-7 h-7 text-[10px] shrink-0 shadow-sm" />
                        <div className="min-w-0 flex-1">
                            <div className="flex items-baseline justify-between mb-0.5"><span className="text-[11px] font-bold text-stone-800 truncate">{parent.sender_name || 'Teammate'}</span> <span className="text-[9px] text-stone-400 font-medium mr-5">{parent.time}</span></div>
                            {parent.attachment_path && parent.attachment_type === 'image' && (
                                <div className="mb-2 overflow-hidden rounded-lg border border-stone-200 bg-white">
                                    <img src={parent.attachment_url || (parent.attachment_path.startsWith('http') || parent.attachment_path.startsWith('/storage') ? parent.attachment_path : `/storage/${parent.attachment_path}`)} alt="Thread parent attachment" className="max-h-24 w-full object-cover" onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />
                                </div>
                            )}
                            {parent.attachment_path && parent.attachment_type === 'document' && (<div className="mb-2 flex items-center gap-2 rounded-lg border border-stone-200 bg-white px-2 py-1.5 text-xs text-stone-600"><FileIcon size={12} className="text-stone-400" /> <span className="truncate">Document Attachment</span></div>)}
                            <p className="text-xs text-stone-600 leading-relaxed break-words whitespace-pre-wrap">{renderMessageTextWithMentions(parent.text, auth?.user, !!parent.team_channel_id)}</p>
                            {parent.reactions && parent.reactions.length > 0 && (
                                <div className="flex flex-wrap gap-1 mt-2">
                                    {parent.reactions.map((react) => (
                                        <button
                                            key={react.emoji}
                                            type="button"
                                            onClick={() => onToggleReaction && onToggleReaction(parent.id, react.emoji)}
                                            className={`inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-[10px] font-semibold shadow-3xs transition select-none ${ react.reacted_by_me ? 'bg-clay-50 border-clay-300 text-clay-700 hover:bg-clay-100' : 'bg-white border-stone-200 text-stone-600 hover:bg-stone-50' }`}
                                            title={react.users_list ? react.users_list.join(', ') : ''}
                                        >
                                            <Twemoji emoji={react.emoji} className="w-3 h-3" />
                                            <span>{react.count}</span>
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                        <div className="absolute right-3 top-3 opacity-0 group-hover:opacity-100 transition-opacity">
                            <button type="button" onClick={() => setActivePickerId(activePickerId === parent.id ? null : parent.id)} className={`p-1 rounded text-stone-400 hover:bg-stone-200 hover:text-stone-600 transition relative ${activePickerId === parent.id ? 'bg-stone-205 text-stone-600' : ''}`} title="Add reaction">
                                <Smile size={12} />
                            </button>
                            {activePickerId === parent.id && (<ReactionPicker activeEmoji={parent.reactions?.find(r => r.reacted_by_me)?.emoji} onSelect={(emoji) => { onToggleReaction && onToggleReaction(parent.id, emoji); setActivePickerId(null); }} onClose={() => setActivePickerId(null)} className="absolute right-0 top-full mt-1 z-20" />)}
                        </div>
                    </div>
                </div>
                <div className="flex-1 overflow-y-auto p-4 space-y-3.5 bg-[#FAF9F6]"><div className="text-[10px] font-bold uppercase tracking-wider text-stone-450 text-center mb-1"> Replies</div>
                    {loading ? (
                        <div className="flex justify-center py-8"><span className="w-1.5 h-1.5 bg-stone-300 rounded-full animate-bounce [animation-delay:-0.3s]"></span> <span className="w-1.5 h-1.5 bg-stone-300 rounded-full animate-bounce [animation-delay:-0.15s]"></span> <span className="w-1.5 h-1.5 bg-stone-300 rounded-full animate-bounce"></span></div>
                    ) : error ? (
                        <div className="py-8 text-center px-4 space-y-2"><p className="text-xs text-rose-600 font-semibold">{error}</p> {onRetry && (<button type="button" onClick={onRetry} className="text-xs font-bold text-clay-600 hover:text-clay-700 underline">Try again</button>)}</div>
                    ) : (
                        replies.map((reply) => (
                            <div key={reply.id} className={`flex items-start gap-2.5 group relative ${reply.sender === 'me' ? 'justify-end' : 'justify-start'}`}>
                                {reply.sender === 'me' && (
                                    <div className="flex items-center self-center opacity-0 group-hover:opacity-100 transition-opacity relative">
                                        <button type="button" onClick={() => setActivePickerId(activePickerId === reply.id ? null : reply.id)} className={`p-1 rounded text-stone-400 hover:bg-stone-100 hover:text-stone-600 transition relative ${activePickerId === reply.id ? 'bg-stone-150 text-stone-600' : ''}`} title="Add reaction">
                                            <Smile size={12} />
                                        </button>
                                        {activePickerId === reply.id && (<ReactionPicker activeEmoji={reply.reactions?.find(r => r.reacted_by_me)?.emoji} onSelect={(emoji) => { onToggleReaction && onToggleReaction(reply.id, emoji); setActivePickerId(null); }} onClose={() => setActivePickerId(null)} className="absolute bottom-full mb-1 right-0 z-20" />)}
                                    </div>
                                )}
                                {reply.sender !== 'me' && (<UserAvatar user={{ name: reply.sender_name, avatar: reply.sender_avatar }} className="w-7 h-7 text-[9px] shrink-0 shadow-sm" />)}
                                <div className="flex flex-col max-w-[82%]">
                                    {reply.sender !== 'me' && reply.sender_name && (<span className="text-[9px] font-bold text-stone-400 mb-0.5 ml-0.5">{reply.sender_name}</span>)}
                                    <div className={`rounded-2xl px-3 py-2 shadow-xs text-xs ${ reply.sender === 'me' ? 'rounded-tr-xs bg-clay-600 text-white' : 'rounded-tl-xs border border-stone-200 bg-white text-stone-700' }`}>
                                        {reply.attachment_path && reply.attachment_type === 'image' && (
                                            <div className="mb-1.5 overflow-hidden rounded-lg bg-white/10">
                                                <img src={reply.attachment_url || (reply.attachment_path.startsWith('http') || reply.attachment_path.startsWith('/storage') ? reply.attachment_path : `/storage/${reply.attachment_path}`)} alt="Thread reply attachment" className="max-h-36 w-full object-contain" onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />
                                            </div>
                                        )}
                                        {reply.attachment_path && reply.attachment_type === 'document' && (
                                            <a
                                                href={reply.attachment_url || (reply.attachment_path.startsWith('http') || reply.attachment_path.startsWith('/storage') ? reply.attachment_path : `/storage/${reply.attachment_path}`)}
                                                target="_blank"
                                                rel="noreferrer"
                                                className={`mb-1.5 flex items-center gap-2 rounded-lg border px-2 py-1.5 text-[11px] font-semibold transition ${ reply.sender === 'me' ? 'border-white/15 bg-white/10 text-white hover:bg-white/15' : 'border-stone-200 bg-stone-50 text-stone-700 hover:bg-stone-100' }`}
                                            >
                                                <FileIcon size={12} />
                                                <span className="truncate">Document</span>
                                            </a>
                                        )}
                                        <p className="leading-relaxed break-words whitespace-pre-wrap">{renderMessageTextWithMentions(reply.text, auth?.user, !!parent.team_channel_id)}</p>
                                        <span className={`block text-[9px] mt-1.5 text-right font-medium ${ reply.sender === 'me' ? 'text-white/75' : 'text-stone-400' }`}>{reply.time}</span>
                                    </div>
                                    {reply.reactions && reply.reactions.length > 0 && (
                                        <div className={`flex flex-wrap gap-1 mt-1 ${reply.sender === 'me' ? 'justify-end' : 'justify-start'}`}>
                                            {reply.reactions.map((react) => (
                                                <button
                                                    key={react.emoji}
                                                    type="button"
                                                    onClick={() => onToggleReaction && onToggleReaction(reply.id, react.emoji)}
                                                    className={`inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-[10px] font-semibold shadow-3xs transition select-none ${ react.reacted_by_me ? 'bg-clay-50 border-clay-300 text-clay-700 hover:bg-clay-100' : 'bg-white border-stone-200 text-stone-600 hover:bg-stone-50' }`}
                                                    title={react.users_list ? react.users_list.join(', ') : ''}
                                                >
                                                    <Twemoji emoji={react.emoji} className="w-3 h-3" />
                                                    <span>{react.count}</span>
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                </div>
                                {reply.sender !== 'me' && (
                                    <div className="flex items-center self-center opacity-0 group-hover:opacity-100 transition-opacity relative">
                                        <button type="button" onClick={() => setActivePickerId(activePickerId === reply.id ? null : reply.id)} className={`p-1 rounded text-stone-400 hover:bg-stone-100 hover:text-stone-600 transition relative ${activePickerId === reply.id ? 'bg-stone-150 text-stone-600' : ''}`} title="Add reaction">
                                            <Smile size={12} />
                                        </button>
                                        {activePickerId === reply.id && (<ReactionPicker activeEmoji={reply.reactions?.find(r => r.reacted_by_me)?.emoji} onSelect={(emoji) => { onToggleReaction && onToggleReaction(reply.id, emoji); setActivePickerId(null); }} onClose={() => setActivePickerId(null)} className="absolute bottom-full mb-1 left-0 z-20" />)}
                                    </div>
                                )}
                            </div>
                        ))
                    )}
                    {!loading && !error && replies.length === 0 && (<p className="text-center text-[11px] text-stone-400 italic py-6">No replies yet. Start the thread.</p>)}
                    <div ref={repliesEndRef} />
                </div>
                <ThreadReplyInput parent={parent} onReplySuccess={onReplySuccess} eligibleContacts={eligibleContacts} />
            </motion.div>
        </>
    );
}
const emojiMap = { '👍': '1f44d', '❤️': '2764', '😂': '1f602', '😮': '1f62e', '😢': '1f622', '🙏': '1f64f' };
function Twemoji({ emoji, className = "w-3.5 h-3.5" }) {
    const code = emojiMap[emoji];
    if (!code) return <span className={className}>{emoji}</span>;
    return (
        <img 
            src={`https://cdnjs.cloudflare.com/ajax/libs/twemoji/14.0.2/svg/${code}.svg`} 
            alt={emoji} 
            className={`${className} object-contain inline-block shrink-0`} 
            onError={(e) => {
                e.currentTarget.style.display = 'none';
            }}
        />
    );
}
function ReactionPicker({ onSelect, onClose, activeEmoji, className = '' }) {
    const pickerRef = useRef(null);
    useEffect(() => {
        function handleClickOutside(event) {
            if (pickerRef.current && !pickerRef.current.contains(event.target)) { onClose(); }
        }
        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, [onClose]);
    const emojis = ['👍', '❤️', '😂', '😮', '😢', '🙏'];
    return (
        <div ref={pickerRef} className={`flex items-center gap-1.5 border border-stone-200 bg-white px-2.5 py-1.5 shadow-md rounded-full animate-in fade-in zoom-in-95 duration-100 ${className}`}>
            {emojis.map((emoji) => {
                const isActive = emoji === activeEmoji;
                return (
                    <button key={emoji} type="button" onClick={() => onSelect(emoji)} className={`hover:scale-125 active:scale-95 transition p-1 rounded-lg flex items-center justify-center ${ isActive ? 'bg-clay-50 border border-clay-200 shadow-xs scale-110' : 'hover:bg-stone-50' }`}>
                        <Twemoji emoji={emoji} className="w-4 h-4" />
                    </button>
                );
            })}
        </div>
    );
}
function renderMessageTextWithMentions(text, authUser, isChannel = true) {
    if (!text) return null;
    if (!isChannel) return text;
    const regex = /@\[([^\]]+)\]/g;
    const parts = [];
    let lastIndex = 0;
    let match;
    while ((match = regex.exec(text)) !== null) {
        const matchIndex = match.index;
        const name = match[1];
        if (matchIndex > lastIndex) { parts.push(text.slice(lastIndex, matchIndex)); }
        const isMe = authUser && authUser.name && authUser.name.toLowerCase() === name.toLowerCase();
        parts.push(
            <span key={matchIndex} className={`inline-flex items-center rounded px-1.5 py-0.5 text-xs font-bold font-sans ${ isMe ? 'bg-clay-100 text-clay-850 border border-clay-200' : 'bg-stone-100 text-stone-700 border border-stone-200/60' }`}>@{name}</span>
        );
        lastIndex = regex.lastIndex;
    }
    if (lastIndex < text.length) { parts.push(text.slice(lastIndex)); }
    return parts.length > 0 ? parts : text;
}