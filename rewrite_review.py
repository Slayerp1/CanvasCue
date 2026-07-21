import re

with open('platform/resources/js/pages/canvases/review.tsx', 'r') as f:
    content = f.read()

# 1. Add activeThreadId state
content = content.replace(
    "const [draftAnchor, setDraftAnchor] = useState<ReviewDraftAnchor | null>(null);",
    "const [draftAnchor, setDraftAnchor] = useState<ReviewDraftAnchor | null>(null);\n    const [activeThreadId, setActiveThreadId] = useState<number | null>(null);"
)

# 2. Update highlighted thread effect
content = content.replace(
    "setCommentsOpen(true);",
    "setCommentsOpen(true);\n            setActiveThreadId(canvas.review.highlightedThreadId);"
)

# 3. Clear activeThreadId when creating draft anchor
content = content.replace(
    "setDraftAnchor(nextDraftAnchor);\n                setCommentsOpen(true);",
    "setDraftAnchor(nextDraftAnchor);\n                setActiveThreadId(null);\n                setCommentsOpen(true);"
)
content = content.replace(
    "setDraftAnchor(nextDraftAnchor);\n        setCommentsOpen(true);",
    "setDraftAnchor(nextDraftAnchor);\n        setActiveThreadId(null);\n        setCommentsOpen(true);"
)
content = content.replace(
    "setDraftAnchor(null);\n        commentThreadForm.setData('anchor', null);",
    "setDraftAnchor(null);\n        setActiveThreadId(null);\n        commentThreadForm.setData('anchor', null);"
)
content = content.replace(
    "setDraftAnchor(null);\n                commentThreadForm.reset();",
    "setDraftAnchor(null);\n                setActiveThreadId(null);\n                commentThreadForm.reset();"
)

# 4. Inject ThreadPins inside the iframe wrapper
iframe_wrapper_end = "                                        </div>\n                                    )}"

thread_pins = """                                        </div>
                                    )}

                                    {/* Thread Pins */}
                                    {canRenderTargetFrame && (
                                        <div className="absolute inset-0 z-20 pointer-events-none" style={{ cursor: mode === 'comment' ? 'crosshair' : 'auto' }}>
                                            {canvas.review.threads.map((thread, i) => (
                                                <div
                                                    key={thread.id}
                                                    className="absolute pointer-events-auto"
                                                    style={{
                                                        left: `${thread.anchor.normalized.x * 100}%`,
                                                        top: `${thread.anchor.normalized.y * 100}%`,
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setActiveThreadId(activeThreadId === thread.id ? null : thread.id);
                                                            setDraftAnchor(null);
                                                        }}
                                                        className={`absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full shadow-sm flex items-center justify-center text-[11px] font-semibold text-white transition-transform hover:scale-110 cursor-pointer ${
                                                            activeThreadId === thread.id || canvas.review.highlightedThreadId === thread.id
                                                                ? 'bg-[#2563ff] ring-4 ring-white'
                                                                : thread.status === 'resolved' 
                                                                    ? 'bg-[#10b981] ring-2 ring-white/50 opacity-80'
                                                                    : 'bg-[#2563ff] ring-2 ring-white/80'
                                                        }`}
                                                    >
                                                        {i + 1}
                                                    </button>
                                                    
                                                    {activeThreadId === thread.id && (
                                                        <div className="absolute top-[16px] left-[-170px] w-[340px] z-50 animate-in fade-in zoom-in-95 duration-100">
                                                            <div className="bg-white rounded-[16px] shadow-[0_12px_40px_rgb(0,0,0,0.12)] border border-[#eaeaea] overflow-hidden text-left">
                                                                <ReviewThreadCard
                                                                    thread={thread}
                                                                    assignees={canvas.review.assignees}
                                                                    mentionSuggestions={canvas.review.mentionSuggestions}
                                                                    canvasId={canvas.id}
                                                                    highlighted={false}
                                                                />
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}"""

content = content.replace(iframe_wrapper_end, thread_pins)

# 5. Replace aside entirely
aside_pattern = re.compile(r'<aside.*?</aside>', re.DOTALL)
new_aside = """<aside
                    className={`absolute left-4 bottom-20 z-30 flex max-h-[400px] w-[320px] flex-col overflow-hidden rounded-xl border border-[#dedbd5] bg-white shadow-xl transition-all ${
                        commentsOpen ? 'scale-100 opacity-100' : 'pointer-events-none scale-95 opacity-0'
                    }`}
                >
                    <div className="flex flex-col flex-1 overflow-y-auto p-4">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="text-sm font-semibold">Comments ({canvas.review.counts.totalThreads})</h2>
                            <Button type="button" size="icon" variant="ghost" className="size-6 rounded-full" onClick={() => setCommentsOpen(false)}>
                                <span className="sr-only">Close</span>
                                <span className="text-lg leading-none">&times;</span>
                            </Button>
                        </div>
                        <ThreadFilterBar
                            canvasId={canvas.id}
                            activeFilter={canvas.review.threadFilter}
                            activeSort={canvas.review.threadSort}
                            counts={canvas.review.counts}
                        />
                        <div className="mt-4 grid gap-2">
                            {canvas.review.threads.length === 0 ? (
                                <p className="text-muted-foreground text-xs">No comments yet.</p>
                            ) : (
                                canvas.review.threads.map((thread, i) => (
                                    <button
                                        key={thread.id}
                                        type="button"
                                        className={`flex items-start gap-3 rounded-lg border p-2.5 text-left text-sm transition-colors ${
                                            activeThreadId === thread.id ? 'border-[#2563ff] bg-blue-50/50' : 'border-transparent hover:bg-gray-50'
                                        }`}
                                        onClick={() => {
                                            setActiveThreadId(thread.id);
                                            setDraftAnchor(null);
                                        }}
                                    >
                                        <div className={`mt-0.5 grid size-5 shrink-0 place-items-center rounded-full text-[10px] font-bold text-white ${thread.status === 'resolved' ? 'bg-[#10b981]' : 'bg-[#2563ff]'}`}>
                                            {i + 1}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="truncate font-medium text-[#242424]">{thread.title || 'Untitled thread'}</div>
                                            <div className="text-muted-foreground mt-0.5 truncate text-xs">{thread.comments[0]?.body || 'No comments'}</div>
                                        </div>
                                    </button>
                                ))
                            )}
                        </div>
                    </div>
                </aside>"""
content = aside_pattern.sub(new_aside, content)

# 6. Fix white text on hover contrast issues in footer buttons and filter bar
content = content.replace(
    "bg-[#16b980] px-3 text-sm font-medium text-white hover:bg-[#10a773] hover:text-white",
    "bg-[#16b980] px-3 text-sm font-medium text-white hover:bg-[#10a773]"
)
content = content.replace(
    "bg-[#2563ff] px-3 text-xs font-medium text-white transition-all hover:bg-[#1a4bce]",
    "bg-[#2563ff] px-3 text-xs font-medium text-white transition-all hover:bg-[#1a4bce]"
)

# 7. Clean up ReviewThreadCard styling
old_article = """<article
            id={`thread-${thread.id}`}
            className={`border-sidebar-border/70 rounded-lg border p-3 ${highlighted ? 'ring-2 ring-[#2563ff] ring-offset-2' : ''}`}
        >"""
new_article = """<article
            id={`thread-${thread.id}`}
            className="flex flex-col bg-white p-4"
        >"""
content = content.replace(old_article, new_article)


with open('platform/resources/js/pages/canvases/review.tsx', 'w') as f:
    f.write(content)

