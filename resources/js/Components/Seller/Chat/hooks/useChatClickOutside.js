import { useEffect } from 'react';
export default function useChatClickOutside({ showEmojiPicker, setShowEmojiPicker, emojiPickerRef, showTemplateSelector, setShowTemplateSelector, templateSelectorRef, isDropdownVisible, setShowMentions, mentionsDropdownRef, isSlashDropdownVisible, setShowSlashMenu, slashCommandsDropdownRef }) {
    useEffect(() => {
        const handleClickOutside = (event) => {
            if (showEmojiPicker && emojiPickerRef.current && !emojiPickerRef.current.contains(event.target)) {
                const toggleBtn = event.target.closest('[title="Add emoji"]');
                if (!toggleBtn) { setShowEmojiPicker(false); }
            }
            if (showTemplateSelector && templateSelectorRef.current && !templateSelectorRef.current.contains(event.target)) {
                const toggleBtn = event.target.closest('[title="Quick Templates"]');
                if (!toggleBtn) { setShowTemplateSelector(false); }
            }
            if (isDropdownVisible && mentionsDropdownRef.current && !mentionsDropdownRef.current.contains(event.target)) { setShowMentions(false); }
            if (isSlashDropdownVisible && slashCommandsDropdownRef.current && !slashCommandsDropdownRef.current.contains(event.target)) { setShowSlashMenu(false); }
        };
        document.addEventListener('mousedown', handleClickOutside);
        return () => { document.removeEventListener('mousedown', handleClickOutside); };
    }, [
        showEmojiPicker,
        showTemplateSelector,
        isDropdownVisible,
        isSlashDropdownVisible,
        setShowMentions,
        setShowSlashMenu,
        emojiPickerRef,
        templateSelectorRef,
        mentionsDropdownRef,
        slashCommandsDropdownRef,
        setShowEmojiPicker,
        setShowTemplateSelector,
    ]);
}