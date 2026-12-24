import React from "react";
import { CreditCard } from "lucide-react";
const PaymentStatusBadge = ({ status, method }) => {
    const config = {
        pending: { bg: "bg-yellow-100", text: "text-yellow-700", border: "border-yellow-200", label: "Unpaid" },
        paid: { bg: "bg-green-100", text: "text-green-700", border: "border-green-200", label: "Paid" },
        refund_pending: { bg: "bg-amber-100", text: "text-amber-800", border: "border-amber-200", label: "Refund Pending" },
        refunded: { bg: "bg-purple-100", text: "text-purple-700", border: "border-purple-200", label: "Refunded" },
    };
    const { bg, text, border, label } = config[status] || config["pending"];
    return (
        <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold border whitespace-nowrap shrink-0 ${bg} ${text} ${border}`}><CreditCard size={10} className="shrink-0" /> <span>{label} - {method || "COD"}</span></span>
    );
};
export default PaymentStatusBadge;