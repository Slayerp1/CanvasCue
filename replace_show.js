const fs = require('fs');
let content = fs.readFileSync('platform/resources/js/pages/projects/show.tsx', 'utf8');

// Import ProjectSettingsDialog
if (!content.includes('import { ProjectSettingsDialog }')) {
    content = content.replace(
        "import { MoveCanvasDialog } from '@/components/move-canvas-dialog';",
        "import { MoveCanvasDialog } from '@/components/move-canvas-dialog';\nimport { ProjectSettingsDialog } from '@/components/project-settings-dialog';"
    );
}

// Remove EmailReminderPreview
content = content.replace(/\/\/ ──+[\s\S]+?function EmailReminderPreview[\s\S]+?\}\n\n/m, '');

// The states we want to remove
const statesToRemove = [
    /const updateUrlParams = [\s\S]+?^\s*};\n/m,
    /const handleSetSettingsOpen = [\s\S]+?^\s*};\n/m,
    /const handleSetSettingsTab = [\s\S]+?^\s*};\n/m,
    /const handleSetSelectedCanvasId = [\s\S]+?^\s*};\n/m,
    /const getTodayDateString = [\s\S]+?^\s*};\n/m,
    /const getTimezoneName = [\s\S]+?^\s*};\n/m,
    /const formatDeadlineText = [\s\S]+?^\s*};\n/m,
    /const formatReminderDateTime = [\s\S]+?^\s*};\n/m,
    /const formatCreationText = [\s\S]+?^\s*};\n/m,
    /const handleSettingsProjectSave = [\s\S]+?^\s*};\n/m,
    /const handleSaveDeadline = [\s\S]+?^\s*};\n/m,
    /const handleDeleteDeadline = [\s\S]+?^\s*};\n/m,
    /const fetchReminders = [\s\S]+?^\s*};\n/m,
    /useEffect\(\(\) => \{\n\s*if \(selectedCanvasIdForDeadline\) \{[\s\S]+?^\s*\}\n\s*\}, \[selectedCanvasIdForDeadline\]\);\n/m,
    /const handleDeleteReminder = [\s\S]+?^\s*};\n/m,
    /const handleCreateReminders = [\s\S]+?^\s*};\n/m,
    /const handleAddReminderDate = [\s\S]+?^\s*};\n/m,
];

statesToRemove.forEach(regex => {
    content = content.replace(regex, '');
});

// Remove states declarations manually
content = content.replace(/const updateForm = useForm\([\s\S]+?\}\);\n/m, '');
content = content.replace(/const \[settingsTab, setSettingsTab\] = useState[\s\S]+?\}\);\n/m, '');
content = content.replace(/const \[selectedCanvasIdForDeadline, setSelectedCanvasIdForDeadline\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[deadlineDate, setDeadlineDate\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[deadlineTime, setDeadlineTime\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[isSavingDeadline, setIsSavingDeadline\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[isRemindersExpanded, setIsRemindersExpanded\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[reminder24h, setReminder24h\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[reminder1h, setReminder1h\] = useState[^\n]+\n/m, '');

// Reminders Sub-view States
content = content.replace(/\/\/ Reminders Sub-view States\n/m, '');
content = content.replace(/const \[showRemindersSubView, setShowRemindersSubView\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[remindersTab, setRemindersTab\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[reminderEmails, setReminderEmails\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[emailInput, setEmailInput\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[reminderDate, setReminderDate\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[reminderTime, setReminderTime\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[reminderDatesList, setReminderDatesList\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[canvasReminders, setCanvasReminders\] = useState[^\n]+\n/m, '');
content = content.replace(/const \[remindersError, setRemindersError\] = useState[^\n]+\n/m, '');

// Replace the modal component with ProjectSettingsDialog
content = content.replace(
    /\{\/\* Project Settings Modal \*\/\}[\s\S]+?(?=\{\/\* Delete Project Confirmation Dialog \*\/\}|\{\/\* Delete Project)/m,
    `{/* Project Settings Dialog */}
            <ProjectSettingsDialog
                project={project}
                open={isProjectSettingsOpen}
                onClose={() => setIsProjectSettingsOpen(false)}
            />\n\n            `
);

// We need to fix handleSetSettingsOpen in the code since we removed it
content = content.replace(/handleSetSettingsOpen\(true\)/g, 'setIsProjectSettingsOpen(true)');
content = content.replace(/handleSetSettingsOpen\(false\)/g, 'setIsProjectSettingsOpen(false)');

fs.writeFileSync('platform/resources/js/pages/projects/show.tsx', content);
