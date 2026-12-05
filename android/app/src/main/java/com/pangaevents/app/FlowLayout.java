package com.pangaevents.app;

import android.content.Context;
import android.util.AttributeSet;
import android.view.View;
import android.view.ViewGroup;

/** Wrapping row layout with centred lines (the website's flex-wrap occasion bar). */
public class FlowLayout extends ViewGroup {
    private int rowGap;

    public FlowLayout(Context context, AttributeSet attrs) {
        super(context, attrs);
        rowGap = Images.dp(context, 7.7f);
    }

    @Override
    protected void onMeasure(int widthMeasureSpec, int heightMeasureSpec) {
        int maxWidth = MeasureSpec.getSize(widthMeasureSpec) - getPaddingLeft() - getPaddingRight();
        int lineWidth = 0;
        int lineHeight = 0;
        int height = 0;
        for (int i = 0; i < getChildCount(); i++) {
            View child = getChildAt(i);
            if (child.getVisibility() == GONE) continue;
            measureChild(child, MeasureSpec.makeMeasureSpec(maxWidth, MeasureSpec.AT_MOST), heightMeasureSpec);
            if (lineWidth > 0 && lineWidth + child.getMeasuredWidth() > maxWidth) {
                height += lineHeight + rowGap;
                lineWidth = 0;
                lineHeight = 0;
            }
            lineWidth += child.getMeasuredWidth();
            lineHeight = Math.max(lineHeight, child.getMeasuredHeight());
        }
        height += lineHeight + getPaddingTop() + getPaddingBottom();
        setMeasuredDimension(MeasureSpec.getSize(widthMeasureSpec), resolveSize(height, heightMeasureSpec));
    }

    @Override
    protected void onLayout(boolean changed, int l, int t, int r, int b) {
        int maxWidth = r - l - getPaddingLeft() - getPaddingRight();
        int top = getPaddingTop();
        int start = 0;
        while (start < getChildCount()) {
            int lineWidth = 0;
            int lineHeight = 0;
            int end = start;
            while (end < getChildCount()) {
                View child = getChildAt(end);
                if (child.getVisibility() != GONE) {
                    if (lineWidth > 0 && lineWidth + child.getMeasuredWidth() > maxWidth) break;
                    lineWidth += child.getMeasuredWidth();
                    lineHeight = Math.max(lineHeight, child.getMeasuredHeight());
                }
                end++;
            }
            // Spread free space evenly around items, like flex: 1 0 max-content.
            int free = Math.max(0, maxWidth - lineWidth);
            int visible = 0;
            for (int i = start; i < end; i++) if (getChildAt(i).getVisibility() != GONE) visible++;
            int extra = visible == 0 ? 0 : free / visible;
            int left = getPaddingLeft();
            for (int i = start; i < end; i++) {
                View child = getChildAt(i);
                if (child.getVisibility() == GONE) continue;
                int width = child.getMeasuredWidth() + extra;
                int childLeft = left + (width - child.getMeasuredWidth()) / 2;
                int childTop = top + (lineHeight - child.getMeasuredHeight()) / 2;
                child.layout(childLeft, childTop, childLeft + child.getMeasuredWidth(), childTop + child.getMeasuredHeight());
                left += width;
            }
            top += lineHeight + rowGap;
            start = end;
        }
    }
}
