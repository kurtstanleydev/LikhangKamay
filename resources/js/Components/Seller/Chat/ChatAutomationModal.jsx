import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { X, Sparkles, MessageSquare, Bot, Plus, Trash2, Edit2, CheckCircle2 } from 'lucide-react';
import { useToast } from '@/Components/ToastContext';
import { useConfirm } from '@/hooks/useConfirm';
export default function ChatAutomationModal({ isOpen, onClose, autoReplySettings = null, chatTemplates = [], canEdit = true }) {
    const hasAutoReply = Boolean(autoReplySettings);
    const [activeTab, setActiveTab] = useState(hasAutoReply ? 'auto-reply' : 'templates');
    const { addToast } = useToast();
    const { confirm, ConfirmationDialog } = useConfirm();
    const autoReplyForm = useForm({ auto_reply_on_completion: autoReplySettings?.enabled ?? true, auto_reply_completion_message: autoReplySettings?.message || '' });
    const [prevSettings, setPrevSettings] = useState(autoReplySettings);
    if (autoReplySettings !== prevSettings) {
        setPrevSettings(autoReplySettings);
        autoReplyForm.setData({ auto_reply_on_completion: autoReplySettings?.enabled ?? true, auto_reply_completion_message: autoReplySettings?.message || '' });
    }
    const [editingTemplateId, setEditingTemplateId] = useState(null);
    const templateForm = useForm({ title: '', shortcut: '', content: '' });
    if (!isOpen) return null;
    const handleSaveAutoReply = (e) => {
        e.preventDefault();
        autoReplyForm.post(route('chat.auto-reply.update'), {
            preserveScroll: true,
            onSuccess: () => { addToast('Order completion auto-reply settings saved!', 'success'); },
            onError: (errs) => {
                const firstError = Object.values(errs || {})[0];
                addToast(firstError || 'Failed to save auto-reply settings.', 'error');
            }
        });
    };
    const insertToken = (token) => {
        autoReplyForm.setData('auto_reply_completion_message', (autoReplyForm.data.auto_reply_completion_message || '') + ` ${token} `);
    };
    const handleSaveTemplate = (e) => {
        e.preventDefault();
        if (editingTemplateId) {
            templateForm.put(route('chat.templates.update', editingTemplateId), {
                preserveScroll: true,
                onSuccess: () => {
                    addToast('Template updated successfully.', 'success');
                    resetTemplateForm();
                },
                onError: (errs) => {
                    const firstError = Object.values(errs || {})[0];
                    addToast(firstError || 'Failed to update template.', 'error');
                }
            });
        } else {
            templateForm.post(route('chat.templates.store'), {
                preserveScroll: true,
                onSuccess: () => {
                    addToast('Quick template added.', 'success');
                    resetTemplateForm();
                },
                onError: (errs) => {
                    const firstError = Object.values(errs || {})[0];
                    addToast(firstError || 'Failed to save template.', 'error');
                }
            });
        }
    };
    const handleEditTemplate = (tmpl) => {
        setEditingTemplateId(tmpl.id);
        templateForm.setData({ title: tmpl.title || '', shortcut: tmpl.shortcut || '', content: tmpl.content || tmpl.message || '' });
    };
    const handleDeleteTemplate = async (id) => {
        const ok = await confirm({ title: 'Delete Quick Reply Template?', message: 'This canned template will be permanently removed from your chat shortcuts.', confirmText: 'Delete Template', intent: 'danger' });
        if (!ok) return;
        templateForm.delete(route('chat.templates.destroy', id), {
            preserveScroll: true,
            onSuccess: () => {
                addToast('Template removed.', 'info');
                if (editingTemplateId === id) resetTemplateForm();
            },
            onError: (errs) => {
                const firstError = Object.values(errs || {})[0];
                addToast(firstError || 'Failed to delete template.', 'error');
            }
        });
    };
    const resetTemplateForm = () => {
        setEditingTemplateId(null);
        templateForm.reset();
    };
    return (
        <div className="fixed inset-0 z-[250] flex items-end sm:items-center justify-center bg-stone-900/60 p-0 sm:p-4 backdrop-blur-sm animate-in fade-in duration-200">
            <div className="relative w-full max-w-2xl rounded-t-[2.5rem] sm:rounded-3xl bg-white shadow-2xl border-t sm:border border-stone-200 overflow-hidden flex flex-col max-h-[92vh] pb-[calc(env(safe-area-inset-bottom,0px)+1rem)] sm:pb-0">
                <div className="sm:hidden w-full flex justify-center pt-3 pb-1 bg-stone-50/70"><div className="w-12 h-1.5 bg-stone-300 rounded-full" /></div>
                <div className="flex items-center justify-between border-b border-stone-100 px-6 py-4 bg-stone-50/70"><div className="flex items-center gap-2.5"><div className="p-2 bg-clay-100 text-clay-700 rounded-xl"> <Bot size={18} /></div> <h2 className="text-sm font-bold text-stone-900 leading-tight">Chat Automation & Templates</h2></div>
                    <button onClick={onClose} className="rounded-full p-2 text-stone-400 hover:bg-stone-200/60 hover:text-stone-700 transition min-h-[44px] min-w-[44px] flex items-center justify-center"><X size={18} /></button>
                </div>
                <div className="flex border-b border-stone-100 bg-white px-6">
                    {hasAutoReply && (
                        <button onClick={() => setActiveTab('auto-reply')} className={`flex items-center gap-2 py-3 px-1 text-xs font-bold border-b-2 transition ${ activeTab === 'auto-reply' ? 'border-clay-600 text-clay-700' : 'border-transparent text-stone-400 hover:text-stone-600' }`}>
                            <Sparkles size={14} />
                            Order Completion Auto-Reply
                        </button>
                    )}
                    <button onClick={() => setActiveTab('templates')} className={`flex items-center gap-2 py-3 px-1 text-xs font-bold border-b-2 transition ${ activeTab === 'templates' ? 'border-clay-600 text-clay-700' : 'border-transparent text-stone-400 hover:text-stone-600' }`}>
                        <MessageSquare size={14} />
                        Quick Reply Templates ({chatTemplates.length})
                    </button>
                </div>
                <div className="flex-1 overflow-y-auto p-5">
                    {activeTab === 'auto-reply' && hasAutoReply && (
                        <form onSubmit={handleSaveAutoReply} className="space-y-4">
                            <div className="flex items-center justify-between gap-4 rounded-2xl border border-stone-200/80 bg-stone-50/50 px-4 py-3.5">
                                <span className="text-xs font-bold text-stone-900">Send thank-you message when order is completed</span>
                                <label className="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" checked={Boolean(autoReplyForm.data.auto_reply_on_completion)} disabled={!canEdit} onChange={(e) => autoReplyForm.setData('auto_reply_on_completion', e.target.checked)} className="sr-only peer" />
                                    <div className="w-10 h-5 bg-stone-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-clay-600"></div>
                                </label>
                            </div>
                            {autoReplyForm.data.auto_reply_on_completion && (
                                <div className="space-y-2.5">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <label className="text-[11px] font-bold uppercase tracking-wider text-stone-600">Message Template</label>
                                        <div className="flex flex-wrap items-center gap-1.5 text-[10px]">
                                            <span className="text-stone-400">Insert tag:</span>
                                            <button type="button" onClick={() => insertToken('{order_number}')} className="px-1.5 py-0.5 bg-stone-100 hover:bg-clay-50 border border-stone-200/80 rounded font-mono font-bold text-clay-700 transition">
                                                {"{order_number}"}
                                            </button>
                                            <button type="button" onClick={() => insertToken('{buyer_name}')} className="px-1.5 py-0.5 bg-stone-100 hover:bg-clay-50 border border-stone-200/80 rounded font-mono font-bold text-clay-700 transition">
                                                {"{buyer_name}"}
                                            </button>
                                            <button type="button" onClick={() => insertToken('{shop_name}')} className="px-1.5 py-0.5 bg-stone-100 hover:bg-clay-50 border border-stone-200/80 rounded font-mono font-bold text-clay-700 transition">
                                                {"{shop_name}"}
                                            </button>
                                        </div>
                                    </div>
                                    <textarea
                                        value={autoReplyForm.data.auto_reply_completion_message}
                                        disabled={!canEdit}
                                        onChange={(e) => autoReplyForm.setData('auto_reply_completion_message', e.target.value)}
                                        placeholder="Thank you for your purchase! Your order #{order_number} is now complete. We hope you enjoy your handcrafted items!"
                                        rows={3}
                                        maxLength={1000}
                                        className="w-full rounded-2xl border border-stone-200 bg-white p-3 text-base sm:text-xs font-medium text-stone-800 placeholder-stone-400 focus:border-clay-500 focus:ring-0 transition-all resize-y shadow-xs"
                                    />
                                    <div className="text-right text-[10px] text-stone-400">{autoReplyForm.data.auto_reply_completion_message.length}/1000</div>
                                </div>
                            )}
                            <div className="pt-2 border-t border-stone-100 flex justify-end"><button type="submit" disabled={autoReplyForm.processing || !canEdit} className="inline-flex items-center gap-1.5 rounded-xl bg-clay-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-clay-700 disabled:opacity-50 transition"><CheckCircle2 size={14} /> Save Settings</button></div>
                        </form>
                    )}
                    {activeTab === 'templates' && (
                        <div className="space-y-6">
                            <form onSubmit={handleSaveTemplate} className="space-y-3 rounded-2xl border border-stone-200 bg-stone-50/50 p-4">
                                <h4 className="text-xs font-bold uppercase tracking-wider text-stone-700">{editingTemplateId ? 'Edit Quick Template' : 'Add New Quick Reply Template'}</h4>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <input type="text" placeholder="Template Title (e.g. Shipping Time)" value={templateForm.data.title} onChange={(e) => templateForm.setData('title', e.target.value)} required className="rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-medium focus:border-clay-500 focus:ring-0" />
                                    <input type="text" placeholder="Shortcut Keyword (e.g. /shipping)" value={templateForm.data.shortcut} onChange={(e) => templateForm.setData('shortcut', e.target.value)} className="rounded-xl border border-stone-200 bg-white px-3 py-2 text-base sm:text-xs font-medium focus:border-clay-500 focus:ring-0" />
                                </div>
                                <textarea placeholder="Quick reply message body..." value={templateForm.data.content} onChange={(e) => templateForm.setData('content', e.target.value)} required rows={2} className="w-full rounded-xl border border-stone-200 bg-white p-3 text-base sm:text-xs font-medium focus:border-clay-500 focus:ring-0 resize-none" />
                                <div className="flex items-center justify-between pt-1">
                                    {editingTemplateId && (<button type="button" onClick={resetTemplateForm} className="text-xs font-bold text-stone-500 hover:text-stone-800">Cancel Editing</button>)}
                                    <button type="submit" disabled={templateForm.processing || !canEdit} className="ml-auto inline-flex items-center gap-1.5 rounded-xl bg-stone-900 px-4 py-2 text-xs font-bold text-white hover:bg-stone-800 disabled:opacity-50 transition"><Plus size={14} /> {editingTemplateId ? 'Update Template' : 'Save Template'}</button>
                                </div>
                            </form>
                            <div className="space-y-2">
                                <h4 className="text-xs font-bold uppercase tracking-wider text-stone-500">Existing Templates</h4>
                                {chatTemplates.length > 0 ? (
                                    <div className="divide-y divide-stone-100 rounded-2xl border border-stone-200 bg-white">
                                        {chatTemplates.map((tmpl) => (
                                            <div key={tmpl.id} className="flex items-start justify-between p-3.5 hover:bg-stone-50 transition">
                                                <div className="min-w-0 flex-1 pr-3">
                                                    <div className="flex items-center gap-2"><span className="text-xs font-bold text-stone-900">{tmpl.title}</span> {tmpl.shortcut && (<span className="rounded bg-stone-100 px-1.5 py-0.5 text-[10px] font-mono font-bold text-stone-600">{tmpl.shortcut}</span>)}</div>
                                                    <p className="text-xs text-stone-600 mt-1 line-clamp-2">{tmpl.content || tmpl.message}</p>
                                                </div>
                                                <div className="flex items-center gap-1 shrink-0">
                                                    <button onClick={() => handleEditTemplate(tmpl)} className="p-1.5 text-stone-400 hover:text-stone-700 hover:bg-stone-100 rounded-lg transition">
                                                        <Edit2 size={14} />
                                                    </button>
                                                    <button onClick={() => handleDeleteTemplate(tmpl.id)} className="p-1.5 text-stone-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition">
                                                        <Trash2 size={14} />
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="rounded-2xl border border-dashed border-stone-200 p-6 text-center text-xs text-stone-400">No quick reply templates created yet. Add your first template above!</div>
                                )}
                            </div>
                        </div>
                    )}
                </div>
                {ConfirmationDialog}
            </div>
        </div>
    );
}