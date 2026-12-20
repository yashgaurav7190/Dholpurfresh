import React from "react";
import { Modal as SkoteModal } from "../../../components/ui/modal";

interface ModalProps {
  isOpen: boolean;
  onClose: () => void;
  title?: string;
  children: React.ReactNode;
}

export function Modal({ isOpen, onClose, title, children }: ModalProps) {
  return (
    <SkoteModal
      isOpen={isOpen}
      onClose={onClose}
      title={title}
      size="xl"
      footer={
        <button type="button" className="btn btn-light" onClick={onClose}>
          Close
        </button>
      }
    >
      {children}
    </SkoteModal>
  );
}
