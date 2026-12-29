(function () {
    'use strict';

    function hasOwn(o, k) { return Object.prototype.hasOwnProperty.call(o, k); }

    function applyMove(obj, dx, dy) {
        if (!obj) return;
        if (typeof obj.move === 'function') { obj.move(dx, dy); return; }
        if (obj.data && typeof obj.data === 'object') {
            obj.data.x = (obj.data.x || 0) + dx;
            obj.data.y = (obj.data.y || 0) + dy;
        } else {
            obj.x = (obj.x || 0) + dx;
            obj.y = (obj.y || 0) + dy;
        }
    }

    function applySet(obj, key, val) {
        if (!obj) return;
        if (obj.data && typeof obj.data === 'object' && !(typeof obj.set === 'function')) obj.data[key] = val;
        else if (typeof obj.set === 'function') obj.set(key, val);
        else obj[key] = val;
    }

    function readVal(obj, key) {
        if (!obj) return undefined;
        if (obj.data && typeof obj.data === 'object' && !(typeof obj.get === 'function')) return obj.data[key];
        if (typeof obj.get === 'function') return obj.get(key);
        return obj[key];
    }

    class Command {
        constructor(title) {
            this.title = title || '';
            this.coalesceKey = null;
        }
        execute() { }
        undo()    { }
        merge(other) { return false; }
    }


    class MoveCommand extends Command {
        constructor(obj, dx, dy, title) {
            super(title || 'Move');
            this.obj = obj;
            this.dx = +dx || 0;
            this.dy = +dy || 0;
        }
        execute() { applyMove(this.obj, this.dx, this.dy); }
        undo()    { applyMove(this.obj, -this.dx, -this.dy); }
        merge(other) {
            if (!(other instanceof MoveCommand) || other.obj !== this.obj) return false;
            applyMove(this.obj, other.dx, other.dy);
            this.dx += other.dx; this.dy += other.dy;
            return true;
        }
    }

    class ResizeCommand extends Command {
        constructor(obj, corner, oldBox, newBox, title) {
            super(title || 'Resize');
            this.obj = obj;
            this.corner = corner;
            this.oldBox = oldBox;
            this.newBox = newBox;
        }
        _apply(box) {
            if (!box) return;
            applySet(this.obj, 'x', box.x);
            applySet(this.obj, 'y', box.y);
            applySet(this.obj, 'width', box.width);
            applySet(this.obj, 'height', box.height);
        }
        execute() { this._apply(this.newBox); }
        undo()    { this._apply(this.oldBox); }
        merge(other) {
            if (!(other instanceof ResizeCommand) || other.obj !== this.obj || other.corner !== this.corner) return false;
            this.newBox = other.newBox;
            this._apply(other.newBox);
            return true;
        }
    }

    class AddElementCommand extends Command {
        constructor(arr, obj, title) {
            super(title || 'Add element');
            this.arr = arr;
            this.obj = obj;
        }
        execute() { if (this.arr.indexOf(this.obj) === -1) this.arr.push(this.obj); }
        undo() {
            var i = this.arr.indexOf(this.obj);
            if (i !== -1) this.arr.splice(i, 1);
        }
    }

    class DeleteElementCommand extends Command {
        constructor(arr, obj, title) {
            super(title || 'Delete element');
            this.arr = arr;
            this.obj = obj;
            this.index = -1;
        }
        execute() {
            this.index = this.arr.indexOf(this.obj);
            if (this.index !== -1) this.arr.splice(this.index, 1);
        }
        undo() {
            if (this.index >= 0) this.arr.splice(this.index, 0, this.obj);
        }
    }

    class PropertyChangeCommand extends Command {
        constructor(obj, key, oldVal, newVal, title) {
            super(title || 'Edit ' + key);
            this.obj = obj;
            this.key = key;
            this.oldVal = oldVal;
            this.newVal = newVal;
            this.coalesceKey = 'prop:' + identityOf(obj) + ':' + key;
        }
        execute() { applySet(this.obj, this.key, this.newVal); }
        undo()    { applySet(this.obj, this.key, this.oldVal); }
        merge(other) {
            if (!(other instanceof PropertyChangeCommand) || other.obj !== this.obj || other.key !== this.key) return false;
            this.newVal = other.newVal;
            applySet(this.obj, this.key, other.newVal);
            return true;
        }
    }

    class ZOrderCommand extends Command {
        constructor(els, oldZs, newZs, title) {
            super(title || 'Reorder layers');
            this.els = els;
            this.oldZs = oldZs;
            this.newZs = newZs;
        }
        _apply(zs) {
            for (var i = 0; i < this.els.length; i++) {
                if (zs && i < zs.length) applySet(this.els[i], 'z', zs[i]);
            }
        }
        execute() { this._apply(this.newZs); }
        undo()    { this._apply(this.oldZs); }
    }

    class LineEndpointCommand extends Command {
        constructor(obj, end, oldPt, newPt, title) {
            super(title || 'Move endpoint');
            this.obj = obj;
            this.end = end;
            this.oldPt = oldPt;
            this.newPt = newPt;
        }
        _apply(pt) {
            if (!pt) return;
            if (this.end === 'A') { applySet(this.obj, 'x1', pt.x); applySet(this.obj, 'y1', pt.y); }
            else                  { applySet(this.obj, 'x2', pt.x); applySet(this.obj, 'y2', pt.y); }
        }
        execute() { this._apply(this.newPt); }
        undo()    { this._apply(this.oldPt); }
    }

    function identityOf(obj) {
        if (!obj) return '';
        if (obj.data && typeof obj.data === 'object' && hasOwn(obj.data, 'id')) return String(obj.data.id);
        if (hasOwn(obj, 'id')) return String(obj.id);
        return '';
    }


    class CommandStack {
        constructor() {
            this.undoStack = [];
            this.redoStack = [];
        }
        get canUndo() { return this.undoStack.length > 0; }
        get canRedo() { return this.redoStack.length > 0; }
        get undoDepth() { return this.undoStack.length; }
        get redoDepth() { return this.redoStack.length; }

        run(cmd) {
            if (!cmd) return null;
            var top = this.undoStack.length ? this.undoStack[this.undoStack.length - 1] : null;
            if (cmd.coalesceKey != null && top && top.coalesceKey === cmd.coalesceKey && top.merge(cmd)) {
                this.redoStack.length = 0;
                return top;
            }
            cmd.execute();
            this.undoStack.push(cmd);
            this.redoStack.length = 0;
            return cmd;
        }

        undo() {
            if (!this.undoStack.length) return null;
            var cmd = this.undoStack.pop();
            cmd.undo();
            this.redoStack.push(cmd);
            return cmd;
        }

        redo() {
            if (!this.redoStack.length) return null;
            var cmd = this.redoStack.pop();
            cmd.execute();
            this.undoStack.push(cmd);
            return cmd;
        }

        clear() { this.undoStack.length = 0; this.redoStack.length = 0; }

        commit(cmd) {
            if (!cmd) return null;
            this.undoStack.push(cmd);
            this.redoStack.length = 0;
            return cmd;
        }
    }

    window.Command = Command;
    window.MoveCommand = MoveCommand;
    window.ResizeCommand = ResizeCommand;
    window.AddElementCommand = AddElementCommand;
    window.DeleteElementCommand = DeleteElementCommand;
    window.PropertyChangeCommand = PropertyChangeCommand;
    window.ZOrderCommand = ZOrderCommand;
    window.LineEndpointCommand = LineEndpointCommand;
    window.CommandStack = CommandStack;
})();