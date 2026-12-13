import { useState } from 'react';

export default function useLegalAcceptanceFlow(onAllAccepted, docPair = ['terms', 'privacy']) {
    const [primaryType, secondaryType] = docPair;
    const [legalModal, setLegalModal] = useState({ isOpen: false, type: primaryType });
    const [, setIsGuidingTermsAcceptance] = useState(false);
    const [acceptedLegalDocuments, setAcceptedLegalDocuments] = useState({
        [primaryType]: false,
        [secondaryType]: false,
    });

    const openLegalModal = (type) => {
        setLegalModal({ isOpen: true, type });
    };

    const closeLegalModal = () => {
        setLegalModal((previous) => ({ ...previous, isOpen: false }));
    };

    const openNextRequiredLegalModal = (documents = acceptedLegalDocuments) => {
        if (!documents[primaryType]) {
            setLegalModal({ isOpen: true, type: primaryType });
            return;
        }

        if (!documents[secondaryType]) {
            setLegalModal({ isOpen: true, type: secondaryType });
            return;
        }

        setIsGuidingTermsAcceptance(false);
        setLegalModal((previous) => ({ ...previous, isOpen: false }));
        onAllAccepted?.(true);
    };

    const handleLegalModalClose = (payload = {}) => {
        if (!payload.accepted) {
            setIsGuidingTermsAcceptance(false);
        }
        closeLegalModal();
    };

    const handleLegalAccept = () => {
        const currentType = legalModal.type;
        const updatedDocuments = {
            ...acceptedLegalDocuments,
            [currentType]: true,
        };

        setAcceptedLegalDocuments(updatedDocuments);

        if (currentType === primaryType && !updatedDocuments[secondaryType]) {
            setLegalModal({ isOpen: true, type: secondaryType });
            return false;
        }

        if (currentType === secondaryType && !updatedDocuments[primaryType]) {
            setLegalModal({ isOpen: true, type: primaryType });
            return false;
        }

        setIsGuidingTermsAcceptance(false);
        setLegalModal((previous) => ({ ...previous, isOpen: false }));
        onAllAccepted?.(true);
        return true;
    };

    const handleLegalBack = () => {
        const previousType = legalModal.type === primaryType ? secondaryType : primaryType;
        setLegalModal({ isOpen: true, type: previousType });
    };

    const canEnableTermsCheckbox = Boolean(acceptedLegalDocuments[primaryType] && acceptedLegalDocuments[secondaryType]);

    const handleTermsCheckboxChange = (e) => {
        if (!e.target.checked) {
            onAllAccepted?.(false);
            return;
        }

        if (canEnableTermsCheckbox) {
            onAllAccepted?.(true);
            return;
        }

        onAllAccepted?.(false);
        setIsGuidingTermsAcceptance(true);
        openNextRequiredLegalModal();
    };

    const isPrimaryAgreed = Boolean(acceptedLegalDocuments[primaryType]);
    const isSecondaryAgreed = Boolean(acceptedLegalDocuments[secondaryType]);
    const isBothAgreed = isPrimaryAgreed && isSecondaryAgreed;
    const currentDocAccepted = Boolean(acceptedLegalDocuments[legalModal.type]);
    const counterpartAccepted = legalModal.type === primaryType ? isSecondaryAgreed : isPrimaryAgreed;

    let modalStep = null;
    let modalTotalSteps = null;
    let modalHasNextStep = false;

    if (!isBothAgreed) {
        modalTotalSteps = 2;
        if (!counterpartAccepted && !currentDocAccepted) {
            modalStep = 1;
            modalHasNextStep = true;
        } else if (counterpartAccepted && !currentDocAccepted) {
            modalStep = 2;
            modalHasNextStep = false;
        } else {
            modalStep = 1;
            modalHasNextStep = true;
        }
    }

    return {
        legalModal,
        acceptedLegalDocuments,
        canEnableTermsCheckbox,
        openLegalModal,
        closeLegalModal,
        openNextRequiredLegalModal,
        handleLegalModalClose,
        handleLegalAccept,
        handleLegalBack,
        handleTermsCheckboxChange,
        modalStep,
        modalTotalSteps,
        modalHasNextStep,
    };
}
