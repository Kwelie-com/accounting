(function () {
    'use strict';

    if (!window.Command) throw new Error('DocumentModel requires window.Command (load Command.js first)');

    class DocumentModel {
        constructor(initialElements) {
            this.pages = [Array.isArray(initialElements) ? initialElements : []];
            this.currentPage = 0;
        }
        pageCount() { return this.pages.length; }
        currentElements() { return this.pages[this.currentPage] || this.pages[0] || []; }
        setPage(idx) {
            if (idx < 0 || idx >= this.pages.length || idx === this.currentPage) return false;
            this.currentPage = idx;
            return true;
        }
        canRemovePage() { return this.pages.length > 1; }
    }

    class AddPageCommand extends window.Command {
        constructor(model, title) {
            super(title || 'Add page');
            this.model = model;
            this.addedIndex = -1;
            this.prevPage = -1;
            this.coalesceKey = null;
        }
        execute() {
            this.prevPage = this.model.currentPage;
            this.model.pages.push([]);
            this.addedIndex = this.model.pages.length - 1;
            this.model.currentPage = this.addedIndex;
            return this.addedIndex;
        }
        undo() {
            if (this.addedIndex < 0) return;
            this.model.pages.splice(this.addedIndex, 1);
            this.model.currentPage = Math.max(0, Math.min(this.prevPage, this.model.pages.length - 1));
            this.addedIndex = -1;
        }
    }

    class RemovePageCommand extends window.Command {
        constructor(model, idx, title) {
            super(title || 'Remove page');
            this.model = model;
            this.idx = (typeof idx === 'number') ? idx : null;
            this.removedEls = null;
            this.prevPage = -1;
            this.coalesceKey = null;
        }
        execute() {
            if (this.model.pages.length <= 1) return false;
            var i = (this.idx == null) ? this.model.currentPage : this.idx;
            if (i < 0 || i >= this.model.pages.length) return false;
            this.removedEls = this.model.pages[i];
            this.prevPage = this.model.currentPage;
            this.model.pages.splice(i, 1);
            this.idx = i;
            this.model.currentPage = Math.max(0, Math.min(this.prevPage, this.model.pages.length - 1));
            return true;
        }
        undo() {
            if (this.removedEls == null) return;
            this.model.pages.splice(this.idx, 0, this.removedEls);
            this.model.currentPage = this.idx;
            this.removedEls = null;
        }
    }

    window.DocumentModel = DocumentModel;
    window.AddPageCommand = AddPageCommand;
    window.RemovePageCommand = RemovePageCommand;
})();